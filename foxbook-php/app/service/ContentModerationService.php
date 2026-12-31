<?php

namespace app\service;

use app\model\BaseModel;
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
use app\model\UsersModel;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use support\Db;
use Throwable;

/** 微信机审是唯一自动公开入口；历史 moderation_version=NULL 不冒充重新检测。 */
class ContentModerationService
{
    public const PENDING = 0;
    public const APPROVED = 1;
    public const MANUAL = 2;
    public const REJECTED = 3;
    public const ERROR = 4;

    private const MODELS = [
        'post' => PostModel::class,
        'discuss' => DiscussModel::class,
        'comment' => CommentsModel::class,
        'secondhand' => SecondhandItemModel::class,
        'ride' => RideModel::class,
        'job' => JobModel::class,
        'secondhand_message' => SecondhandMessageModel::class,
        'ride_message' => RideMessageModel::class,
        'job_message' => JobMessageModel::class,
    ];

    public function prepare(string $userId, string $text, array $images = [], int $scene = 3): array
    {
        // 必须在微信调用及其异常捕获之前执行，命中不得转为检测异常或人工待审。
        (new SensitiveWordService())->assertAllowed($text);
        $user = UsersModel::checkUser($userId);
        $openid = trim((string) $user->openid);
        if ($openid === '') {
            throw new RuntimeException('请先使用微信登录后再提交内容');
        }
        if (!in_array($scene, [1, 2, 3, 4], true)) {
            throw new RuntimeException('内容检测场景无效');
        }
        $keys = [];
        foreach ($images as $image) {
            if (!is_string($image) || trim($image) === '' || mb_strlen($image) > 1024) {
                throw new RuntimeException('图片 object key 无效');
            }
            $keys[] = trim($image);
        }
        $keys = array_values(array_unique($keys));
        try {
            // 必须是原文；不能先替换敏感词再送检。
            $result = (new WeChatMnpService())->checkTextResult($openid, $text, $scene);
            if ($this->identityError($result)) {
                throw new RuntimeException('微信身份不满足内容检测要求，请重新使用微信登录后提交', 61010);
            }
            [$taskStatus, $reason] = $this->decision($result);
        } catch (Throwable $e) {
            if ($e->getCode() === 61010 || $this->identityError(['errcode' => $e->getCode(), 'errmsg' => $e->getMessage()])) {
                throw new RuntimeException('微信身份不满足内容检测要求，请重新使用微信登录后提交', 61010, $e);
            }
            $result = ['error' => $e->getMessage()];
            $taskStatus = 'error';
            $reason = '微信内容检测异常，请稍后重试';
        }
        $status = match ($taskStatus) {
            'pass' => $keys === [] ? self::APPROVED : self::PENDING,
            'manual' => self::MANUAL,
            default => self::ERROR,
        };
        return [
            'version' => Uuid::uuid7()->toString(),
            'status' => $status,
            'reason' => $reason,
            'openid' => $openid,
            'images' => $keys,
            'scene' => $scene,
            'text_result' => $result,
        ];
    }

    public function attributes(array $plan): array
    {
        return [
            // 创建行到 start 之间也必须不可见；计划结果只由完整任务汇总生效。
            'moderation_status' => self::PENDING,
            'moderation_reason' => $this->reason((string) ($plan['reason'] ?? '')),
            'moderation_version' => (string) $plan['version'],
        ];
    }

    /** 业务行须已提交；先持久化全部任务，再在事务外调用微信。完成后刷新传入实例。 */
    public function start(string $type, BaseModel $model, array $plan): void
    {
        $class = $this->modelClass($type);
        if (!$model instanceof $class || !$model->exists) {
            throw new RuntimeException('审核目标模型无效');
        }
        if (Db::connection()->transactionLevel() > 0) {
            throw new RuntimeException('请在业务事务提交后启动内容检测');
        }
        $id = (string) $model->getKey();
        $version = (string) $plan['version'];
        $taskIds = Db::transaction(function () use ($type, $class, $id, $version, $plan) {
            $row = $this->lockTarget($type, $id);
            if (!$row || (string) $row->moderation_version !== $version) {
                return [];
            }
            // 同一 version 重复 start 绝不重复提交或重建任务。
            if (ContentModerationTaskModel::where('type', $type)->where('target_id', $id)->where('version', $version)->exists()) {
                return [];
            }
            [$textStatus] = $this->decision($plan['text_result']);
            ContentModerationTaskModel::create([
                'type' => $type, 'target_id' => $id, 'version' => $version,
                'kind' => 'text', 'object_key' => '', 'object_hash' => hash('sha256', ''),
                'status' => $textStatus, 'result' => $plan['text_result'],
                'errors' => $textStatus === 'error' ? $plan['text_result'] : null,
                'attempts' => 1, 'completed_at' => date('Y-m-d H:i:s'),
            ]);
            $ids = [];
            foreach ($plan['images'] as $key) {
                $task = ContentModerationTaskModel::create([
                    'type' => $type, 'target_id' => $id, 'version' => $version,
                    'kind' => 'image', 'object_key' => $key, 'object_hash' => hash('sha256', $key),
                    'status' => 'pending', 'attempts' => 0,
                ]);
                $ids[] = (string) $task->id;
            }
            $this->aggregate($type, $row);
            return $ids;
        });
        foreach ($taskIds as $taskId) {
            $this->submitImage($type, $id, $version, $taskId, $plan);
        }
        $this->reconcile($type, $id);
        $model->refresh();
    }

    public function reconcile(string $type, string $id): ?BaseModel
    {
        $class = $this->modelClass($type);
        return Db::transaction(function () use ($type, $id, $class) {
            $row = $this->lockTarget($type, $id);
            if ($row) {
                $this->aggregate($type, $row);
            }
            return $row;
        });
    }

    public function review(string $type, string $id, bool $approve, string $reason, string $adminId): BaseModel
    {
        $class = $this->modelClass($type);
        $reason = trim($reason);
        if ($adminId === '' || (!$approve && $reason === '') || mb_strlen($reason) > 500) {
            throw new RuntimeException('审核人及驳回原因不能为空，原因不能超过500字');
        }
        return Db::transaction(function () use ($type, $class, $id, $approve, $reason, $adminId) {
            $row = $this->lockTarget($type, $id);
            if (!$row || (int) $row->moderation_status !== self::MANUAL || !$row->moderation_version) {
                throw new RuntimeException('仅微信已转人工的内容可以人工审核');
            }
            if ($approve) {
                [$text] = (new ContentModerationRetryService())->material($type, $row);
                (new SensitiveWordService())->assertAllowed($text);
            }
            $tasks = $this->tasks($type, $row)->lockForUpdate()->get();
            if ($tasks->isEmpty() || $tasks->contains(fn ($task) => in_array($task->status, ['pending', 'error'], true))) {
                throw new RuntimeException('检测尚未完成或存在异常，不能人工放行');
            }
            if ($approve && !$this->parentsApproved($type, $row)) {
                $this->apply($type, $row, self::ERROR, '关联内容不存在、未通过审核或已结束，不能公开');
                $this->log($type, $row, 'machine_' . self::ERROR, (string) $row->moderation_reason);
                return $row;
            }
            $this->apply($type, $row, $approve ? self::APPROVED : self::REJECTED, $reason);
            $this->log($type, $row, $approve ? 'approve' : 'reject', $reason, $adminId);
            if ($approve) {
                $this->approved($type, $row);
            } else {
                $owner = str_ends_with($type, '_message') ? (string) $row->from_user_id : (string) $row->user_id;
                MessageService::sendMessage('system', $owner,
                    mb_substr('你提交的内容未通过人工审核，原因：' . $reason, 0, 255, 'UTF-8'),
                    \app\model\MessageModel::TYPE_SYSTEM);
            }
            return $row;
        });
    }

    /**
     * 管理员保存话题时由人工直接公开，不把无微信身份的种子作者伪装成机审结果。
     * 每次保存都换审核版本，使旧版本的异步回调失效。
     */
    public function publishDiscussByAdmin(string $id, string $adminId, string $reason): DiscussModel
    {
        $id = trim($id);
        $adminId = trim($adminId);
        $reason = trim($reason);
        if ($id === '' || $adminId === '' || $reason === '' || mb_strlen($reason) > 500) {
            throw new RuntimeException('管理员及公开原因不能为空，原因不能超过500字');
        }

        return Db::transaction(function () use ($id, $adminId, $reason) {
            $topic = $this->lockTarget('discuss', $id);
            if (!$topic instanceof DiscussModel) {
                throw new RuntimeException('话题不存在');
            }
            $topic->moderation_status = self::APPROVED;
            $topic->moderation_reason = null;
            $topic->moderation_version = Uuid::uuid7()->toString();
            $topic->save();
            $this->log('discuss', $topic, 'approve', $reason, $adminId);
            $this->approved('discuss', $topic);

            return $topic;
        });
    }

    /** 未知 trace 返回 false 让旧模块处理；收件日志保证早到回调不丢失。 */
    public function callback(array $message): bool
    {
        $trace = trim((string) ($message['trace_id'] ?? ''));
        if ($trace === '' || strlen($trace) > 128) {
            return false;
        }
        ContentModerationLogModel::query()->insertOrIgnore([
            'id' => Uuid::uuid7()->toString(), 'type' => '', 'target_id' => '', 'version' => null,
            'decision' => 'callback_received', 'admin_id' => null, 'reason' => null,
            'trace_id' => $trace, 'payload' => json_encode($message, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $task = ContentModerationTaskModel::where('trace_id', $trace)->first();
        if (!$task) {
            return false;
        }
        $class = $this->modelClass((string) $task->type);
        Db::transaction(function () use ($task, $class, $trace) {
            // 父内容→根/父评论→目标→任务，和删除、人工审核保持同序。
            $row = $this->lockTarget((string) $task->type, (string) $task->target_id);
            $locked = ContentModerationTaskModel::whereKey($task->id)->lockForUpdate()->first();
            if (!$locked || $locked->status !== 'pending') {
                return;
            }
            $inbox = ContentModerationLogModel::where('trace_id', $trace)->first();
            [$status, $reason] = $this->decision((array) $inbox->payload);
            $locked->status = $status;
            $locked->result = $inbox->payload;
            $locked->errors = $status === 'error' ? ['message' => $reason, 'response' => $inbox->payload] : null;
            $locked->completed_at = date('Y-m-d H:i:s');
            $locked->save();
            if ($row && (string) $row->moderation_version === (string) $locked->version) {
                $this->aggregate((string) $locked->type, $row);
            }
        });
        return true;
    }

    /** 由业务接入数据库计数、通知和积分；在业务行锁事务内运行，禁止网络调用。 */
    public function onApproved(string $type, BaseModel $model): void
    {
        (new ModerationPublicationService())->onApproved($type, $model);
    }

    private function submitImage(string $type, string $id, string $version, string $taskId, array $plan): void
    {
        $claimed = Db::transaction(function () use ($type, $id, $version, $taskId) {
            $row = $this->lockTarget($type, $id);
            $task = ContentModerationTaskModel::whereKey($taskId)->lockForUpdate()->first();
            if (!$row || (string) $row->moderation_version !== $version || !$task || (int) $task->attempts !== 0) {
                return null;
            }
            $task->attempts = 1;
            $task->submitted_at = date('Y-m-d H:i:s');
            $task->save();
            return (string) $task->object_key;
        });
        if ($claimed === null) {
            return;
        }
        try {
            $response = (new WeChatMnpService())->mediaCheckAsync($plan['openid'], FileService::getFileUrl($claimed), 2, (int) ($plan['scene'] ?? 3));
            $result = json_decode((string) $response, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($result) && $this->identityError($result)) {
                throw new RuntimeException('微信身份不满足图片检测要求，请重新使用微信登录后提交', 61010);
            }
            if (!is_array($result) || (int) ($result['errcode'] ?? -1) !== 0 || empty($result['trace_id'])) {
                throw new RuntimeException('微信图片检测提交失败：' . json_encode($result, JSON_UNESCAPED_UNICODE));
            }
            $trace = trim((string) $result['trace_id']);
            if (strlen($trace) > 128 || $trace === '') {
                throw new RuntimeException('微信图片检测 trace_id 无效');
            }
            // trace 持久化后立即重放收件日志；不持有数据库锁等待网络。
            ContentModerationTaskModel::whereKey($taskId)->where('status', 'pending')->update(['trace_id' => $trace]);
            $inbox = ContentModerationLogModel::where('trace_id', $trace)->first();
            if ($inbox) {
                $this->callback((array) $inbox->payload);
            }
        } catch (Throwable $e) {
            ContentModerationTaskModel::whereKey($taskId)->where('status', 'pending')->update([
                'status' => 'error', 'errors' => json_encode(['message' => $e->getMessage(), 'code' => $e->getCode()], JSON_UNESCAPED_UNICODE),
                'completed_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function aggregate(string $type, BaseModel $row): void
    {
        if (!$row->moderation_version || in_array((int) $row->moderation_status, [self::REJECTED], true)) {
            return;
        }
        // 人工决定是最终决定，重复回调/汇总不能撤销它。
        if (ContentModerationLogModel::where('type', $type)->where('target_id', $row->getKey())
            ->where('version', $row->moderation_version)->whereIn('decision', ['approve', 'reject'])->exists()) {
            return;
        }
        $tasks = $this->tasks($type, $row)->lockForUpdate()->get();
        if ($tasks->isEmpty()) {
            return;
        }
        $statuses = $tasks->pluck('status')->all();
        if (in_array('error', $statuses, true)) {
            $status = self::ERROR;
            $reason = '微信内容检测异常，请稍后重试';
            if ($tasks->contains(fn ($task) => (int) ($task->errors['code'] ?? 0) === 61010
                || $this->identityError((array) ($task->result ?? [])))) {
                $reason = '微信身份不满足内容检测要求，请重新使用微信登录后提交';
            }
        } elseif (in_array('pending', $statuses, true)) {
            $status = self::PENDING;
            $reason = '微信图片检测中';
        } elseif (in_array('manual', $statuses, true)) {
            $status = self::MANUAL;
            $reason = '微信检测建议人工复核';
        } else {
            $status = self::APPROVED;
            $reason = '';
        }
        if ($status === self::APPROVED && !$this->parentsApproved($type, $row)) {
            $status = self::ERROR;
            $reason = '关联内容不存在、未通过审核或已结束，不能公开';
        }
        if ($status === self::APPROVED) {
            [$text] = (new ContentModerationRetryService())->material($type, $row);
            try {
                (new SensitiveWordService())->assertAllowed($text);
            } catch (RuntimeException $e) {
                // 等待图片回调期间新增禁词，同样不能自动发布。
                $status = self::REJECTED;
                $reason = $e->getMessage();
            }
        }
        $changed = (int) $row->moderation_status !== $status;
        $this->apply($type, $row, $status, $reason);
        if ($changed) {
            $this->log($type, $row, 'machine_' . $status, $reason);
        }
        if ($status === self::APPROVED) {
            $this->approved($type, $row);
        }
    }

    private function apply(string $type, BaseModel $row, int $status, string $reason): void
    {
        $row->moderation_status = $status;
        $row->moderation_reason = $this->reason($reason);
        if (in_array($type, ['secondhand', 'ride', 'job'], true) && !in_array((int) $row->status, [40, 50], true)) {
            $row->status = match ($status) { self::APPROVED => 20, self::REJECTED => 60, default => 10 };
            // 分类模块原有 reject_reason 只有200字，完整理由保存在公共字段和日志。
            $row->reject_reason = $status === self::REJECTED ? mb_substr($reason, 0, 200) : null;
        }
        $row->save();
    }

    private function approved(string $type, BaseModel $row): void
    {
        if (in_array($type, ['secondhand', 'ride', 'job'], true) && in_array((int) $row->status, [40, 50], true)) {
            return;
        }
        if (ContentModerationLogModel::where('type', $type)->where('target_id', $row->getKey())
            ->where('version', $row->moderation_version)->where('decision', 'published')->exists()) {
            return;
        }
        $this->onApproved($type, $row);
        $this->log($type, $row, 'published', '');
    }

    private function log(string $type, BaseModel $row, string $decision, string $reason, ?string $adminId = null): void
    {
        ContentModerationLogModel::create([
            'type' => $type, 'target_id' => (string) $row->getKey(), 'version' => $row->moderation_version,
            'decision' => $decision, 'reason' => $this->reason($reason), 'admin_id' => $adminId,
        ]);
    }

    /** 必须在事务内使用。父引用变更则放弃此次操作，绝不持子锁再追锁新父。 */
    private function lockTarget(string $type, string $id): ?BaseModel
    {
        $class = $this->modelClass($type);
        $snapshot = $class::whereKey($id)->first();
        if (!$snapshot) {
            return null;
        }
        $references = [];
        if ($type === 'comment') {
            $references = ['post_id', 'root_id', 'parent_id'];
            PostModel::whereKey($snapshot->post_id)->lockForUpdate()->first();
            foreach (['root_id', 'parent_id'] as $field) {
                $ancestorId = (string) $snapshot->{$field};
                if ($ancestorId !== '' && $ancestorId !== '0' && $ancestorId !== $id) {
                    CommentsModel::whereKey($ancestorId)->lockForUpdate()->first();
                }
            }
        } elseif (in_array($type, ['secondhand_message', 'ride_message', 'job_message'], true)) {
            $references = ['item_id'];
            $parentClass = $this->modelClass(substr($type, 0, -8));
            $parentClass::whereKey($snapshot->item_id)->lockForUpdate()->first();
        }
        $row = $class::whereKey($id)->lockForUpdate()->first();
        if (!$row) {
            return null;
        }
        foreach ($references as $field) {
            if ((string) $row->{$field} !== (string) $snapshot->{$field}) {
                return null;
            }
        }
        return $row;
    }

    /** 所有父行已经由 lockTarget 按序锁定；此处使用当前锁读核对公开条件。 */
    private function parentsApproved(string $type, BaseModel $row): bool
    {
        if ($type === 'comment') {
            $post = PostModel::whereKey($row->post_id)->lockForUpdate()->first();
            if (!$post || (int) $post->moderation_status !== self::APPROVED
                || (int) $post->status !== PostModel::STATUS_ON_SHELF) {
                return false;
            }
            foreach (['root_id', 'parent_id'] as $field) {
                $ancestorId = (string) $row->{$field};
                if ($ancestorId === '' || $ancestorId === '0') {
                    continue;
                }
                if ($ancestorId === (string) $row->getKey()) {
                    return false;
                }
                $ancestor = CommentsModel::whereKey($ancestorId)->lockForUpdate()->first();
                if (!$ancestor || (int) $ancestor->moderation_status !== self::APPROVED
                    || (int) $ancestor->status !== CommentsModel::STATUS_ON_SHELF
                    || (string) $ancestor->post_id !== (string) $row->post_id) {
                    return false;
                }
            }
        } elseif (in_array($type, ['secondhand_message', 'ride_message', 'job_message'], true)) {
            $parentClass = $this->modelClass(substr($type, 0, -8));
            $item = $parentClass::whereKey($row->item_id)->lockForUpdate()->first();
            return $item && (int) $item->moderation_status === self::APPROVED && (int) $item->status === 20;
        }
        return true;
    }

    private function tasks(string $type, BaseModel $row)
    {
        return ContentModerationTaskModel::where('type', $type)->where('target_id', $row->getKey())->where('version', $row->moderation_version);
    }

    private function modelClass(string $type): string
    {
        return self::MODELS[$type] ?? throw new RuntimeException('不支持的审核内容类型');
    }

    private function decision(array $result): array
    {
        if (!array_key_exists('errcode', $result) || (int) $result['errcode'] !== 0) {
            return ['error', '微信内容检测异常'];
        }
        return match ($result['result']['suggest'] ?? null) {
            'pass' => ['pass', ''],
            'review', 'risky' => ['manual', '微信检测建议人工复核'],
            default => ['error', '微信内容检测结果不完整'],
        };
    }

    private function identityError(array $result): bool
    {
        return in_array((int) ($result['errcode'] ?? 0), [40003, 40028, 61010], true)
            || (bool) preg_match('/invalid\s*openid|openid.*(?:invalid|expired)|用户.*(?:未登录|未访问)|微信身份/iu', (string) ($result['errmsg'] ?? ''));
    }

    private function reason(string $reason): ?string
    {
        return $reason === '' ? null : mb_substr($reason, 0, 500);
    }
}
