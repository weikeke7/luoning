<?php

namespace app\queue\redis;

use app\model\ActivityMessageModel;
use app\service\ActivityMessageService;
use Webman\RedisQueue\Consumer;

class ActivityMessagePush implements Consumer
{
    public string $queue = ActivityMessageService::QUEUE_NAME;

    public string $connection = 'default';

    public function consume($data)
    {
        $activityId = trim((string) ($data['activity_message_id'] ?? ''));
        if ($activityId === '') {
            return;
        }

        $activity = ActivityMessageModel::find($activityId);
        if (!$activity) {
            return;
        }

        $status = (int) $activity->status;
        if (in_array($status, [
            ActivityMessageModel::STATUS_SENT,
            ActivityMessageModel::STATUS_OFFLINE,
        ], true)) {
            return;
        }

        $service = new ActivityMessageService();
        $service->dispatch($activity);
    }

    public function onConsumeFailure(\Throwable $exception, array $package): void
    {
        $activityId = trim((string) ($package['data']['activity_message_id'] ?? ''));
        if ($activityId === '') {
            return;
        }

        $activity = ActivityMessageModel::find($activityId);
        if (!$activity) {
            return;
        }

        (new ActivityMessageService())->markFailed($activity, $exception);
    }
}
