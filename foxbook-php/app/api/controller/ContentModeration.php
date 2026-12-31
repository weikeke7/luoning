<?php

namespace app\api\controller;

use app\service\ContentModerationRetryService;
use RuntimeException;
use support\Request;
use support\exception\BusinessException;

class ContentModeration extends BaseApi
{
    public function retry(Request $request)
    {
        $userId = $this->getUserId();
        $type = $request->input('type', '');
        $id = $request->input('id', '');
        if (!is_string($type) || !is_string($id) || trim($id) === '' || strlen($id) > 36) {
            return $this->fail('审核目标参数无效');
        }
        try {
            $row = (new ContentModerationRetryService())->retry($type, trim($id), (string) $userId);
            // 不返回任务/plan/微信响应；只公开调用方需要的目标审核字段。
            $result = [
                'id' => (string) $row->id,
                'type' => $type,
                'moderation_status' => (int) $row->moderation_status,
                'moderation_reason' => $row->moderation_reason,
                'moderation_version' => $row->moderation_version,
            ];
            if (in_array($type, ['secondhand', 'ride', 'job'], true)) {
                $result['status'] = (int) $row->status;
            }
            return $this->success($result, '已重新提交微信检测');
        } catch (RuntimeException | BusinessException $e) {
            return $this->fail($e->getMessage());
        }
    }
}
