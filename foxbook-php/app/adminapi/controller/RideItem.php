<?php

namespace app\adminapi\controller;

use app\model\RideModel;
use app\service\RideService;
use app\service\ContentModerationService;
use RuntimeException;
use support\exception\BusinessException;
use Webman\Http\Request;

class RideItem extends BaseAdminApi
{
    protected $dataModel = RideModel::class;

    protected array $with = [
        'user:id,nickname,avatar',
    ];

    protected array $allowSearch = [
        'user_id',
        'type',
        'status',
        'moderation_status',
        'title',
        'depart',
        'destination',
        'created_at',
    ];

    protected array $searchConfig = [
        'title' => ['type' => 'like'],
        'depart' => ['type' => 'like'],
        'destination' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getItemDetail(Request $request)
    {
        $id = trim((string) $request->get('id', ''));
        if ($id === '') {
            return $this->fail('顺风车ID不能为空');
        }

        $item = RideModel::with([
            'user:id,nickname,avatar,sn',
        ])->find($id);
        if (!$item) {
            return $this->fail('顺风车信息不存在');
        }

        // 后台详情需要查看发布者填写的联系方式
        $item->makeVisible(['contact']);

        return $this->success($item, '获取顺风车详情成功');
    }

    /**
     * 审核：仅待审核记录可流转到拼车中/已驳回。
     */
    public function auditItem(Request $request)
    {
        $data = $request->post();
        $id = trim((string) ($data['id'] ?? ''));
        $status = (int) ($data['status'] ?? 0);
        $reason = isset($data['reject_reason']) ? (string) $data['reject_reason'] : null;

        if ($id === '') {
            return $this->fail('顺风车ID不能为空');
        }

        try {
            $item = (new RideService())->audit($id, $status, $reason, (string) $request->admin_id);
            return $this->success($item, $status === RideModel::STATUS_ACTIVE ? '审核通过' : '已驳回');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function auditContent(Request $request)
    {
        $id = trim((string) $request->post('id', '')); $approve = $request->post('approve'); $reason = trim((string) $request->post('reason', ''));
        if ($id === '' || !in_array($approve, [true, false, 0, 1, '0', '1'], true)) return $this->fail('参数无效');
        if (!$approve && $reason === '') return $this->fail('驳回必须填写原因');
        try { return $this->success((new ContentModerationService())->review('ride', $id, (bool) $approve, $reason, (string) $request->admin_id), $approve ? '审核通过' : '已驳回'); } catch (\Throwable $e) { return $this->fail($e->getMessage()); }
    }

    public function offShelf(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        if ($id === '') {
            return $this->fail('顺风车ID不能为空');
        }

        try {
            $item = (new RideService())->offShelfByAdmin($id);
            return $this->success($item, '已下架');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function deleteItem(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        if ($id === '') {
            return $this->fail('顺风车ID不能为空');
        }

        try {
            (new RideService())->deleteByAdmin($id);
            return $this->success(null, '删除成功');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function batchDeleteItems(Request $request)
    {
        $ids = $request->post('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return $this->fail('请选择要删除的顺风车信息');
        }

        try {
            (new RideService())->batchDeleteByAdmin($ids);
            return $this->success(null, '批量删除成功');
        } catch (BusinessException | RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }
}
