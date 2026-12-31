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
use RuntimeException;
use support\Db;
use support\Log;
use Throwable;

/** 只有用户携有效微信身份主动重新送检；后台恢复只标记故障，不代替用户绕过检测。 */
class ContentModerationRetryService
{
    public const TIMEOUT_SECONDS = 35 * 60;
    private const MODELS = [
        'post' => PostModel::class, 'discuss' => DiscussModel::class, 'comment' => CommentsModel::class,
        'secondhand' => SecondhandItemModel::class, 'ride' => RideModel::class, 'job' => JobModel::class,
        'secondhand_message' => SecondhandMessageModel::class,
        'ride_message' => RideMessageModel::class, 'job_message' => JobMessageModel::class,
    ];

    public function retry(string $type, string $id, string $userId): BaseModel
    {
        $class = $this->modelClass($type);
        UsersModel::checkUser($userId);
        $snapshot = $class::whereKey($id)->first();
        $this->assertRetryable($type, $snapshot, $userId);
        [$text, $images] = $this->material($type, $snapshot);
        $moderation = new ContentModerationService();
        $plan = $moderation->prepare($userId, $text, $images, str_ends_with($type, '_message') ? 2 : 3);
        $version = (string) $snapshot->moderation_version;
        $state = (int) $snapshot->moderation_status;
        $fingerprint = $this->fingerprint($snapshot);
        $row = Db::transaction(function () use ($type, $id, $userId, $snapshot, $version, $state, $fingerprint, $moderation, $plan, $text, $images) {
            $row = $this->lockTarget($type, $id, $snapshot);
            $this->assertRetryable($type, $row, $userId);
            if ((string) $row->moderation_version !== $version || (int) $row->moderation_status !== $state
                || $this->fingerprint($row) !== $fingerprint) {
                throw new RuntimeException('内容或审核状态已变更，请刷新后重试');
            }
            // 投票及标签也是送检正文；锁住目标后再次读取，避免重试旧选项。
            [$currentText, $currentImages] = $this->material($type, $row);
            if ($currentText !== $text || $currentImages !== $images) {
                throw new RuntimeException('内容已变更，请刷新后重试');
            }
            $row->fill($moderation->attributes($plan));
            if (in_array($type, ['secondhand', 'ride', 'job'], true)) {
                $row->status = 10;
                $row->reject_reason = null;
            }
            $row->save();
            ContentModerationLogModel::create([
                'type' => $type, 'target_id' => $id, 'version' => $plan['version'],
                'decision' => 'retry', 'reason' => '用户重新提交微信检测',
            ]);
            return $row;
        });
        $moderation->start($type, $row, $plan);
        return $row;
    }

    /** 每轮最多处理100条；每条独立事务/异常隔离，绝不自动重新调用微信。 */
    public function recoverBatch(int $limit = 100): int
    {
        $remaining = min(100, max(1, $limit));
        $processed = 0;
        $cutoff = date('Y-m-d H:i:s', time() - self::TIMEOUT_SECONDS);
        foreach (self::MODELS as $type => $class) {
            if ($remaining <= 0) {
                break;
            }
            $rows = $class::where('moderation_status', ContentModerationService::PENDING)
                ->where('updated_at', '<=', $cutoff)->orderBy('updated_at')->limit($remaining)->get();
            foreach ($rows as $snapshot) {
                --$remaining;
                try {
                    $changed = Db::transaction(function () use ($type, $snapshot, $cutoff) {
                        $row = $this->lockTarget($type, (string) $snapshot->id, $snapshot);
                        if (!$row || (int) $row->moderation_status !== ContentModerationService::PENDING
                            || (string) $row->moderation_version !== (string) $snapshot->moderation_version
                            || $this->timestamp($row->updated_at) > strtotime($cutoff)) {
                            return false;
                        }
                        $tasks = ContentModerationTaskModel::where('type', $type)->where('target_id', $row->id)
                            ->where('version', (string) $row->moderation_version)->lockForUpdate()->get();
                        $reason = '微信检测超时或中断，请使用微信登录后重新提交检测';
                        foreach ($tasks as $task) {
                            if ($task->status !== 'pending' || $this->timestamp($task->created_at) > strtotime($cutoff)) {
                                continue;
                            }
                            $task->status = 'error';
                            $task->errors = ['code' => 'timeout', 'message' => $reason];
                            $task->completed_at = date('Y-m-d H:i:s');
                            $task->save();
                        }
                        // 业务已保存但进程在 start 前退出时没有任务，仍必须让用户有恢复入口。
                        $row->moderation_status = ContentModerationService::ERROR;
                        $row->moderation_reason = $reason;
                        $row->save();
                        ContentModerationLogModel::create([
                            'type' => $type, 'target_id' => $row->id, 'version' => $row->moderation_version,
                            'decision' => 'timeout', 'reason' => $reason,
                        ]);
                        return !$tasks->isEmpty();
                    });
                    if ($changed) {
                        (new ContentModerationService())->reconcile($type, (string) $snapshot->id);
                    }
                    ++$processed;
                } catch (Throwable $e) {
                    // 不记录微信响应、openid或正文，避免检测材料进入运行日志。
                    Log::error('审核超时恢复失败', ['type' => $type, 'id' => (string) $snapshot->id, 'exception' => get_class($e)]);
                }
            }
        }
        return $processed;
    }

    private function assertRetryable(string $type, ?BaseModel $row, string $userId): void
    {
        $ownerField = str_ends_with($type, '_message') ? 'from_user_id' : 'user_id';
        if (!$row || (string) $row->{$ownerField} !== $userId) {
            throw new RuntimeException('只能重新检测自己提交的内容');
        }
        if (!in_array((int) $row->moderation_status, [ContentModerationService::PENDING, ContentModerationService::ERROR], true)) {
            throw new RuntimeException('仅检测异常或超时的内容可重新检测');
        }
        if (in_array($type, ['secondhand', 'ride', 'job'], true) && in_array((int) $row->status, [40, 50], true)) {
            throw new RuntimeException('已结束或已下架的内容不能重新检测');
        }
        if ((int) $row->moderation_status === ContentModerationService::PENDING
            && $this->timestamp($row->updated_at) > time() - self::TIMEOUT_SECONDS) {
            throw new RuntimeException('微信检测尚未超时，请勿重复提交');
        }
    }

    public function material(string $type, BaseModel $row): array
    {
        $lines = [];
        foreach (['title', 'name', 'content', 'description', 'contact', 'company', 'location', 'work_time',
            'depart', 'destination', 'region_text', 'category'] as $field) {
            $value = $row->getAttribute($field);
            if (is_scalar($value)) {
                $lines[] = (string) $value;
            }
        }
        $images = array_merge($this->arrayValue($row->getAttribute('media')), $this->arrayValue($row->getAttribute('images')));
        $tags = new ImageTagService();
        $lines[] = $tags->securityText($this->arrayValue($row->getAttribute('media_tags')));
        $lines[] = $tags->securityText($this->arrayValue($row->getAttribute('image_tags')));
        if ($type === 'post') {
            $poll = $row->poll()->with('options')->first();
            if ($poll) {
                $lines[] = (string) $poll->question;
                foreach ($poll->options as $option) {
                    $lines[] = (string) $option->content;
                    $lines[] = $tags->securityText([$this->arrayValue($option->image_tags)]);
                    if (trim((string) $option->image_key) !== '') {
                        $images[] = (string) $option->image_key;
                    }
                }
            }
        }
        return [trim(implode("\n", $lines)), array_values(array_unique(array_filter($images, 'is_string')))];
    }

    private function arrayValue(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? $value : [];
    }

    private function fingerprint(BaseModel $row): string
    {
        $attributes = $row->getAttributes();
        unset($attributes['updated_at']);
        return hash('sha256', json_encode($attributes, JSON_THROW_ON_ERROR));
    }

    private function timestamp(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : (strtotime((string) $value) ?: 0);
    }

    /** 与核心和删除保持父→root→parent→当前行顺序。 */
    private function lockTarget(string $type, string $id, BaseModel $snapshot): ?BaseModel
    {
        $class = $this->modelClass($type);
        $references = [];
        if ($type === 'comment') {
            $references = ['post_id', 'root_id', 'parent_id'];
            PostModel::whereKey($snapshot->post_id)->lockForUpdate()->first();
            foreach (['root_id', 'parent_id'] as $field) {
                if (!in_array((string) $snapshot->{$field}, ['', '0', $id], true)) {
                    CommentsModel::whereKey($snapshot->{$field})->lockForUpdate()->first();
                }
            }
        } elseif (str_ends_with($type, '_message')) {
            $references = ['item_id'];
            $parentClass = $this->modelClass(substr($type, 0, -8));
            $parentClass::whereKey($snapshot->item_id)->lockForUpdate()->first();
        }
        $row = $class::whereKey($id)->lockForUpdate()->first();
        foreach ($references as $field) {
            if ($row && (string) $row->{$field} !== (string) $snapshot->{$field}) {
                throw new RuntimeException('关联内容已变更，请刷新后重试');
            }
        }
        return $row;
    }

    private function modelClass(string $type): string
    {
        return self::MODELS[$type] ?? throw new RuntimeException('不支持的审核内容类型');
    }
}
