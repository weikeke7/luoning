<?php
namespace app\adminapi\controller;
use app\model\DiscussModel;
use app\model\UsersModel;
use app\service\ContentModerationService;
use app\service\DiscussService;
use Webman\Http\Request;
class Discuss extends BaseAdminApi
{
    protected $dataModel = DiscussModel::class;
    protected array $with = ['user:id,nickname,avatar'];
    protected array $allowSearch = ['title', 'user_id', 'moderation_status', 'created_at'];
    protected array $searchConfig = ['title' => ['type' => 'like'], 'created_at' => ['type' => 'date_range']];
    public function getListByPage(Request $request): mixed
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, (int) $request->input('pageSize', self::DEFAULT_PAGE_SIZE)));
        $query = $this->buildBaseQuery()->withCount(['posts as linked_post_count']);
        $this->handleSearchConditions($query, (array) $request->input('queryForm', []));

        return $this->dataByPage($query->orderBy('created_at', 'desc')->paginate($pageSize));
    }
    public function save(Request $request)
    {
        $id = trim((string) $request->post('id', ''));
        try {
            $topic = (new DiscussService())->saveByAdmin((array) $request->post(), (string) $request->admin_id);
            return $this->success($topic, $id === '' ? '新增成功' : '保存成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }
    public function deleteDiscuss(Request $request)
    {
        try {
            $result = (new DiscussService())->deleteByAdmin((string) $request->post('id', ''));
            return $this->success($result, '删除成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }
    public function searchUsers(Request $request)
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $limit = max(1, min(50, (int) $request->input('limit', 20)));
        $query = UsersModel::query()->select(['id', 'nickname', 'username', 'avatar'])
            ->where('status', UsersModel::STATUS_NORMAL);
        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword) {
                $builder->where('nickname', 'like', '%' . $keyword . '%')
                    ->orWhere('username', 'like', '%' . $keyword . '%');
            });
        }
        $users = $query->orderBy('created_at', 'desc')->limit($limit)->get()->map(static function ($user) {
            return [
                'id' => (string) $user->id,
                'nickname' => (string) ($user->nickname ?: ''),
                'username' => (string) ($user->username ?: ''),
                'avatar' => (string) ($user->avatar ?: ''),
                'label' => trim((string) ($user->nickname ?: $user->username ?: '未知用户')),
            ];
        });
        return $this->success($users);
    }
    public function getDiscussDetail(Request $request) { $row = DiscussModel::with('user')->find($request->get('id')); return $row ? $this->success($row) : $this->fail('话题不存在'); }
    public function auditContent(Request $request) { $id = trim((string) $request->post('id', '')); $approve = $request->post('approve'); $reason = trim((string) $request->post('reason', '')); if ($id === '' || !in_array($approve, [true,false,0,1,'0','1'], true)) return $this->fail('参数无效'); if (!$approve && $reason === '') return $this->fail('驳回必须填写原因'); try { return $this->success((new ContentModerationService())->review('discuss', $id, (bool)$approve, $reason, (string)$request->admin_id), $approve ? '审核通过' : '已驳回'); } catch (\Throwable $e) { return $this->fail($e->getMessage()); } }
}
