<?php

namespace app\service;

use app\model\ActivityMessageModel;
use app\model\MessageModel;
use app\model\UsersModel;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use support\Db;
use Webman\RedisQueue\Client as RedisQueueClient;

class ActivityMessageService
{
    public const QUEUE_NAME = 'activity-message-push';
    private const DELIVERY_CHUNK_SIZE = 500;

    public function createAndDispatch(array $payload, string $adminId): ActivityMessageModel
    {
        $targetUserIds = $this->normalizeTargetUserIds(
            (int) $payload['target_type'],
            $payload['user_ids'] ?? []
        );

        $activity = ActivityMessageModel::create([
            'title' => trim((string) $payload['title']),
            'cover' => trim((string) ($payload['cover'] ?? '')) ?: null,
            'summary' => $this->buildSummary(
                (int) $payload['content_type'],
                trim((string) ($payload['url'] ?? '')),
                (string) ($payload['content'] ?? '')
            ),
            'content_type' => (int) $payload['content_type'],
            'url' => trim((string) ($payload['url'] ?? '')) ?: null,
            'content' => (int) $payload['content_type'] === ActivityMessageModel::CONTENT_TYPE_RICHTEXT
                ? (string) ($payload['content'] ?? '')
                : null,
            'target_type' => (int) $payload['target_type'],
            'target_user_ids' => (int) $payload['target_type'] === ActivityMessageModel::TARGET_TYPE_USERS ? $targetUserIds : [],
            'status' => ActivityMessageModel::STATUS_PENDING,
            'recipient_count' => 0,
            'created_by' => $adminId,
            'failed_reason' => null,
            'sent_at' => null,
        ]);

        try {
            RedisQueueClient::send(self::QUEUE_NAME, [
                'activity_message_id' => (string) $activity->id,
            ]);
        } catch (\Throwable $exception) {
            $this->markFailed($activity, $exception);
            throw $exception;
        }

        return $activity;
    }

    public function dispatch(ActivityMessageModel $activity): void
    {
        $activityId = (string) $activity->id;
        $now = date('Y-m-d H:i:s');

        Db::transaction(function () use ($activityId, $now) {
            // 发送前必须重新加锁读取，避免多个 worker 同时看到 pending 后重复投递。
            $lockedActivity = ActivityMessageModel::where('id', $activityId)->lockForUpdate()->first();
            if (!$lockedActivity) {
                throw new RuntimeException('活动消息不存在');
            }

            if ((int) $lockedActivity->status === ActivityMessageModel::STATUS_SENT) {
                return;
            }

            $preview = trim((string) ($lockedActivity->summary ?: $lockedActivity->title));
            $recipientCount = 0;

            if ((int) $lockedActivity->target_type === ActivityMessageModel::TARGET_TYPE_ALL) {
                // 全量发送走数据库分批，避免把所有用户 ID 一次性拖进 worker 内存。
                UsersModel::query()
                    ->select('id')
                    ->where('status', UsersModel::STATUS_NORMAL)
                    ->chunkById(self::DELIVERY_CHUNK_SIZE, function ($users) use ($lockedActivity, $preview, $now, &$recipientCount) {
                        $recipientCount += $this->insertActivityMessages(
                            (string) $lockedActivity->id,
                            $preview,
                            $users->pluck('id')->all(),
                            $now
                        );
                    }, 'id');
            } else {
                $recipientCount = $this->insertActivityMessages(
                    (string) $lockedActivity->id,
                    $preview,
                    $this->resolveSpecifiedRecipientUserIds($lockedActivity),
                    $now
                );
            }

            $lockedActivity->update([
                'status' => ActivityMessageModel::STATUS_SENT,
                'recipient_count' => $recipientCount,
                'failed_reason' => null,
                'sent_at' => $now,
            ]);
        });
    }

    public function markFailed(ActivityMessageModel $activity, \Throwable $exception): void
    {
        $activity->update([
            'status' => ActivityMessageModel::STATUS_FAILED,
            'failed_reason' => mb_strimwidth(trim($exception->getMessage()), 0, 250, '...'),
        ]);
    }

    public function buildSummary(int $contentType, string $url, string $content): string
    {
        if ($contentType === ActivityMessageModel::CONTENT_TYPE_URL) {
            return '点击查看活动详情';
        }

        $plain = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $plain = preg_replace('/\s+/u', ' ', $plain) ?: '';

        return $plain !== '' ? mb_strimwidth($plain, 0, 120, '...') : '点击查看活动详情';
    }

    public function buildActivityMeta(ActivityMessageModel $activity): array
    {
        return [
            'id' => (string) $activity->id,
            'title' => trim((string) $activity->title),
            'cover' => $this->normalizeCoverUrl((string) ($activity->cover ?? '')),
            'summary' => trim((string) $activity->summary),
            'content_type' => (int) $activity->content_type,
            'content_type_text' => (string) $activity->content_type_text,
            'url' => trim((string) ($activity->url ?? '')),
        ];
    }

    private function normalizeTargetUserIds(int $targetType, array $userIds): array
    {
        if ($targetType !== ActivityMessageModel::TARGET_TYPE_USERS) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $userIds
        ))));
    }

    private function resolveSpecifiedRecipientUserIds(ActivityMessageModel $activity): array
    {
        $targetUserIds = $this->normalizeTargetUserIds(
            (int) $activity->target_type,
            (array) ($activity->target_user_ids ?? [])
        );

        if (empty($targetUserIds)) {
            return [];
        }

        return UsersModel::query()
            ->where('status', UsersModel::STATUS_NORMAL)
            ->whereIn('id', $targetUserIds)
            ->pluck('id')
            ->map(static fn ($id) => (string) $id)
            ->all();
    }

    private function insertActivityMessages(string $activityId, string $preview, array $userIds, string $now): int
    {
        $userIds = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $userIds
        ))));

        if (empty($userIds)) {
            return 0;
        }

        $rows = [];
        foreach ($userIds as $userId) {
            $rows[] = [
                'id' => Uuid::uuid7()->toString(),
                'user_id' => 'system',
                'to_user_id' => $userId,
                'post_id' => null,
                'activity_message_id' => $activityId,
                'content' => $preview,
                'type' => MessageModel::TYPE_ACTIVITY,
                'is_read' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // 配合唯一索引，保证重试/并发时不会出现重复投递。
        MessageModel::query()->insertOrIgnore($rows);

        return count($userIds);
    }

    private function normalizeCoverUrl(string $cover): string
    {
        $cover = trim($cover);
        if ($cover === '') {
            return '';
        }

        return FileService::getFileUrl($cover);
    }
}
