<?php

namespace app\adminapi\controller;

use app\model\ActivityMessageModel;
use app\model\UsersModel;
use app\service\ActivityMessageService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class ActivityMessage extends BaseAdminApi
{
    protected $dataModel = ActivityMessageModel::class;
    protected array $with = ['creator'];
    protected array $allowSearch = ['title', 'status', 'target_type', 'content_type', 'created_at'];
    protected array $searchConfig = [
        'title' => ['type' => 'like'],
        'created_at' => ['type' => 'date_range'],
    ];

    public function getListByPage(Request $request): mixed
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, (int) $request->input('pageSize', self::DEFAULT_PAGE_SIZE)));
        $queryForm = $request->input('queryForm', []);

        $query = $this->buildBaseQuery();
        $this->handleSearchConditions($query, $queryForm);

        if (array_key_exists('status', $queryForm) && $queryForm['status'] !== '' && $queryForm['status'] !== null) {
            $query->where('status', (int) $queryForm['status']);
        }

        if (array_key_exists('target_type', $queryForm) && $queryForm['target_type'] !== '' && $queryForm['target_type'] !== null) {
            $query->where('target_type', (int) $queryForm['target_type']);
        }

        if (array_key_exists('content_type', $queryForm) && $queryForm['content_type'] !== '' && $queryForm['content_type'] !== null) {
            $query->where('content_type', (int) $queryForm['content_type']);
        }

        return $this->dataByPage($query->orderBy('created_at', 'desc')->paginate($pageSize));
    }

    public function save(Request $request)
    {
        $raw = $request->post();

        try {
            $params = v::input($raw, [
                'title' => v::stringType()->notEmpty()->length(1, 100)->setName('活动标题'),
                'cover' => v::stringType()->notEmpty()->length(1, 500)->setName('活动封面'),
                'content_type' => v::intVal()->in([
                    ActivityMessageModel::CONTENT_TYPE_URL,
                    ActivityMessageModel::CONTENT_TYPE_RICHTEXT,
                ])->setName('内容类型'),
                'target_type' => v::intVal()->in([
                    ActivityMessageModel::TARGET_TYPE_ALL,
                    ActivityMessageModel::TARGET_TYPE_USERS,
                ])->setName('推送范围'),
                'url' => v::optional(v::stringType()->length(1, 500)->regex('/^https?:\/\/.+/'))->setName('活动地址'),
                'content' => v::optional(v::stringType()->setName('富文本内容')),
                'user_ids' => v::optional(v::arrayType())->setName('推送用户'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        if ((int) $params['content_type'] === ActivityMessageModel::CONTENT_TYPE_URL && empty($params['url'])) {
            return $this->fail('请填写活动地址');
        }

        if ((int) $params['content_type'] === ActivityMessageModel::CONTENT_TYPE_RICHTEXT && trim((string) ($params['content'] ?? '')) === '') {
            return $this->fail('请填写活动内容');
        }

        if ((int) $params['target_type'] === ActivityMessageModel::TARGET_TYPE_USERS && empty($params['user_ids'])) {
            return $this->fail('请选择至少一个用户');
        }

        try {
            $activity = (new ActivityMessageService())->createAndDispatch($params, (string) $request->admin_id);

            return $this->success([
                'id' => (string) $activity->id,
            ], '提交成功，正在发送中');
        } catch (\Throwable $e) {
            return $this->fail('发送失败：' . $e->getMessage());
        }
    }

    public function getDetail(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'id' => v::stringType()->notEmpty()->setName('活动消息ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $activity = ActivityMessageModel::with('creator')->find($params['id']);
        if (!$activity) {
            return $this->fail('活动消息不存在');
        }

        return $this->success($activity);
    }

    public function deleteActivity(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('活动消息ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $deletedDeliveries = (new ActivityMessageService())->deleteActivity((string) $params['id']);

            return $this->success(['deleted_deliveries' => $deletedDeliveries], '删除成功');
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function takeOffline(Request $request)
    {
        return $this->changeOnlineStatus($request, 'takeOffline', '活动消息已下架');
    }

    public function putOnline(Request $request)
    {
        return $this->changeOnlineStatus($request, 'putOnline', '活动消息已上架');
    }

    private function changeOnlineStatus(Request $request, string $operation, string $successMessage)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('活动消息ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $service = new ActivityMessageService();
            $activity = $service->{$operation}((string) $params['id']);

            return $this->success([
                'id' => (string) $activity->id,
                'status' => (int) $activity->status,
                'status_text' => (string) $activity->status_text,
            ], $successMessage);
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }
    }

    public function searchUsers(Request $request)
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $limit = max(1, min(50, (int) $request->input('limit', 20)));

        $query = UsersModel::query()
            ->select(['id', 'nickname', 'username', 'avatar'])
            ->where('status', UsersModel::STATUS_NORMAL);

        if ($keyword !== '') {
            $query->where(function ($builder) use ($keyword) {
                $builder->where('nickname', 'like', '%' . $keyword . '%')
                    ->orWhere('username', 'like', '%' . $keyword . '%');
            });
        }

        $users = $query->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(static function ($user) {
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
}
