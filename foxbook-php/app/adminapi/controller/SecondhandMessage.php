<?php

namespace app\adminapi\controller;

use app\model\SecondhandMessageModel;
use app\model\SecondhandItemModel;
use app\service\ContentModerationService;
use support\Db;
use Webman\Http\Request;

class SecondhandMessage extends BaseAdminApi
{
    protected $dataModel = SecondhandMessageModel::class;

    protected array $with = [
        'item:id,title,images,status',
        'fromUser:id,nickname,avatar',
        'toUser:id,nickname,avatar',
    ];

    protected array $allowSearch = [
        'item_id',
        'from_user_id',
        'to_user_id',
        'is_read',
        'content',
        'moderation_status',
        'created_at',
    ];

    protected array $searchConfig = [
        'content' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function deleteMessage(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        if ($id === '') {
            return $this->fail('留言ID不能为空');
        }

        try {
            // 先锁定闲置行再删除留言并扣减计数，避免与用户并发留言时的计数竞争
            $messageFound = false;
            Db::transaction(function () use ($id, &$messageFound) {
                $message = SecondhandMessageModel::where('id', $id)->lockForUpdate()->first();
                if (!$message) {
                    return;
                }
                $messageFound = true;
                $item = SecondhandItemModel::where('id', $message->item_id)->lockForUpdate()->first();
                $message->delete();
                if ($item && (int) ($message->moderation_status ?? 1) === 1 && (int) $item->message_count > 0) {
                    $item->decrement('message_count');
                }
            });

            if (!$messageFound) {
                return $this->fail('留言不存在');
            }

            return $this->success(null, '删除成功');
        } catch (\Exception $e) {
            return $this->fail('删除留言失败: ' . $e->getMessage());
        }
    }

    public function auditContent(Request $request)
    {
        $id = trim((string) $request->post('id', '')); $approve = $request->post('approve'); $reason = trim((string) $request->post('reason', ''));
        if ($id === '' || !in_array($approve, [true, false, 0, 1, '0', '1'], true)) return $this->fail('参数无效');
        if (!$approve && $reason === '') return $this->fail('驳回必须填写原因');
        try { return $this->success((new ContentModerationService())->review('secondhand_message', $id, (bool) $approve, $reason, (string) $request->admin_id), $approve ? '审核通过' : '已驳回'); } catch (\Throwable $e) { return $this->fail($e->getMessage()); }
    }
}
