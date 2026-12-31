<?php

namespace app\adminapi\controller;

use app\model\AdminsModel;
use app\model\CommentsModel;
use app\model\ContentModerationLogModel;
use app\model\ContentModerationTaskModel;
use app\model\DiscussModel;
use app\model\JobMessageModel;
use app\model\JobModel;
use app\model\PostModel;
use app\model\RideMessageModel;
use app\model\RideModel;
use app\model\SecondhandItemModel;
use app\model\SecondhandMessageModel;
use app\service\FileService;
use Webman\Http\Request;

/** 管理端机审证据只读接口；类型映射必须白名单，禁止按用户输入实例化任意类。 */
class ContentModeration extends BaseAdminApi
{
    private const TYPES = [
        'post' => [PostModel::class, '帖子'],
        'comment' => [CommentsModel::class, '评论'],
        'discuss' => [DiscussModel::class, '话题'],
        'jobItem' => [JobModel::class, '招聘'],
        'rideItem' => [RideModel::class, '顺风车'],
        'secondhandItem' => [SecondhandItemModel::class, '闲置'],
        'jobMessage' => [JobMessageModel::class, '招聘留言'],
        'rideMessage' => [RideMessageModel::class, '顺风车留言'],
        'secondhandMessage' => [SecondhandMessageModel::class, '闲置留言'],
    ];

    public function getDetail(Request $request)
    {
        $type = trim((string) $request->input('type', ''));
        $id = trim((string) $request->input('id', ''));
        if (!isset(self::TYPES[$type]) || $id === '') {
            return $this->fail('审核详情参数无效');
        }

        // 通用详情权限不能越过对应业务模块的内容访问权限。
        $listPath = '/adminapi/' . $type . '/getListByPage';
        if (!(new \app\service\AdminPermissionService())->hasPathPermission((string) $request->admin_id, $listPath)) {
            return $this->fail('暂无对应内容的查看权限', 403);
        }
        [$modelClass, $kind] = self::TYPES[$type];
        $row = $modelClass::find($id);
        if (!$row) {
            return $this->fail($kind . '不存在');
        }
        $version = trim((string) ($row->moderation_version ?? ''));
        $tasks = $version === '' ? collect() : ContentModerationTaskModel::query()
            ->where('type', $this->coreType($type))
            ->where('target_id', (string) $row->getKey())
            ->where('version', $version)
            ->orderBy('created_at')
            ->get();

        $riskCategories = [];
        $taskData = [];
        foreach ($tasks as $task) {
            $result = $this->safeJson($task->result);
            $errors = $this->safeJson($task->errors);
            $riskCategories = array_merge($riskCategories, $this->risks($result));
            $riskCategories = array_merge($riskCategories, $this->risks($errors));
            $item = [
                'kind' => (string) $task->kind,
                'object_key' => (string) $task->object_key,
                'status' => (string) $task->status,
                'result' => $this->sanitize($result),
                'errors' => $this->sanitize($errors),
                'trace_id' => $task->trace_id ? (string) $task->trace_id : null,
            ];
            if ((string) $task->kind === 'image' && (string) $task->object_key !== '') {
                $item['image_url'] = FileService::getFileUrl((string) $task->object_key);
            }
            $taskData[] = $item;
        }

        $logs = ContentModerationLogModel::query()
            ->where('type', $this->coreType($type))
            ->where('target_id', (string) $row->getKey())
            ->when($version !== '', static fn ($query) => $query->where('version', $version))
            ->orderBy('created_at')
            ->get();
        $history = [];
        foreach ($logs as $log) {
            $admin = $log->admin_id ? AdminsModel::find($log->admin_id) : null;
            $history[] = [
                'decision' => (string) $log->decision,
                'reason' => $this->sanitize((string) ($log->reason ?? '')),
                'admin' => $admin ? ['id' => (string) $admin->getKey(), 'name' => (string) ($admin->nickname ?? $admin->username ?? '')] : null,
                'time' => $log->created_at,
            ];
        }

        return $this->success([
            'type' => $type,
            'id' => (string) $row->getKey(),
            'version' => $version !== '' ? $version : null,
            'status' => (int) ($row->moderation_status ?? 0),
            'reason' => (string) ($row->moderation_reason ?? ''),
            'risk_categories' => array_values(array_unique(array_filter($riskCategories))),
            'tasks' => $taskData,
            'history' => $history,
        ], '获取审核详情成功');
    }

    private function coreType(string $type): string
    {
        return match ($type) {
            'jobItem' => 'job', 'rideItem' => 'ride', 'secondhandItem' => 'secondhand',
            'jobMessage' => 'job_message', 'rideMessage' => 'ride_message',
            'secondhandMessage' => 'secondhand_message', default => $type,
        };
    }

    private function safeJson(mixed $value): mixed
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
        }
        return $value;
    }

    private function sanitize(mixed $value, string $key = ''): mixed
    {
        $blocked = ['plan', 'openid', 'secret', 'token', 'accesskey', 'authorization', 'password'];
        foreach ($blocked as $word) {
            if ($key !== '' && str_contains(strtolower($key), $word)) return null;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $childKey => $child) $out[$childKey] = $this->sanitize($child, (string) $childKey);
            return $out;
        }
        if (is_string($value)) {
            // 微信/OSS 错误文本可能回显带签名 URL；保留地址但移除凭证参数。
            return preg_replace_callback(
                '~https?://[^\s<>]+~i',
                static function (array $match): string {
                    $url = $match[0];
                    $parts = parse_url($url);
                    if (!$parts || empty($parts['query'])) return $url;
                    parse_str($parts['query'], $query);
                    foreach (array_keys($query) as $queryKey) {
                        if (preg_match('/(?:token|secret|sign|signature|accesskey|credential|security)/i', (string) $queryKey)) {
                            unset($query[$queryKey]);
                        }
                    }
                    $rebuilt = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
                    if ($query !== []) $rebuilt .= '?' . http_build_query($query);
                    return $rebuilt;
                },
                $value
            ) ?? $value;
        }
        return $value;
    }

    private function risks(mixed $value): array
    {
        if (!is_array($value)) return [];
        $found = [];
        foreach ($value as $key => $child) {
            if (in_array(strtolower((string) $key), ['label', 'category', 'risk_category', 'risk_type', 'scene'], true) && is_string($child)) $found[] = $child;
            $found = array_merge($found, $this->risks($child));
        }
        return $found;
    }
}
