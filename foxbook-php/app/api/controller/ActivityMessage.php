<?php

namespace app\api\controller;

use app\model\MessageModel;
use app\model\ActivityMessageModel;
use app\service\ActivityMessageService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Request;
use support\Response;

class ActivityMessage extends BaseApi
{
    public function getDetail(Request $request): Response
    {
        $userId = $this->getUserId();

        try {
            $params = v::input($request->all(), [
                'message_id' => v::stringType()->notEmpty()->setName('消息ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $message = MessageModel::with('activityMessage')
            ->where('id', $params['message_id'])
            ->where('to_user_id', $userId)
            ->where('type', MessageModel::TYPE_ACTIVITY)
            ->first();

        if (!$message || !$message->activityMessage) {
            return $this->fail('活动消息不存在');
        }
        if ((int) $message->activityMessage->status !== ActivityMessageModel::STATUS_SENT) {
            return $this->fail('活动消息已下架');
        }

        if ((int) ($message->is_read ?? 0) !== 1) {
            $message->update(['is_read' => 1]);
        }

        $activity = $message->activityMessage;
        return $this->success([
            'message_id' => (string) $message->id,
            'activity' => array_merge(
                (new ActivityMessageService())->buildActivityMeta($activity),
                [
                    'content' => (string) ($activity->content ?: ''),
                    'created_at' => $activity->created_at,
                ]
            ),
        ]);
    }
}
