<?php
namespace app\adminapi\controller;
use app\model\DiscussModel;
use app\service\ContentModerationService;
use Webman\Http\Request;
class Discuss extends BaseAdminApi
{
    protected $dataModel = DiscussModel::class;
    protected array $with = ['user:id,nickname,avatar'];
    protected array $allowSearch = ['title', 'user_id', 'moderation_status', 'created_at'];
    protected array $searchConfig = ['title' => ['type' => 'like'], 'created_at' => ['type' => 'date_range']];
    public function getDiscussDetail(Request $request) { $row = DiscussModel::with('user')->find($request->get('id')); return $row ? $this->success($row) : $this->fail('话题不存在'); }
    public function auditContent(Request $request) { $id = trim((string) $request->post('id', '')); $approve = $request->post('approve'); $reason = trim((string) $request->post('reason', '')); if ($id === '' || !in_array($approve, [true,false,0,1,'0','1'], true)) return $this->fail('参数无效'); if (!$approve && $reason === '') return $this->fail('驳回必须填写原因'); try { return $this->success((new ContentModerationService())->review('discuss', $id, (bool)$approve, $reason, (string)$request->admin_id), $approve ? '审核通过' : '已驳回'); } catch (\Throwable $e) { return $this->fail($e->getMessage()); } }
}
