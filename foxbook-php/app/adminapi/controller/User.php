<?php

namespace app\adminapi\controller;

use app\model\AuthTagModel;
use app\model\UserAuthTagModel;
use app\model\UsersModel;
use app\service\MessageService;
use app\service\UserAccountService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class User extends BaseAdminApi
{
    protected $dataModel = UsersModel::class;
    protected array $with = ['authTagItems', 'userLevel'];
    protected array $allowSearch = ['nickname', 'username', 'email', 'phone', 'status'];
    protected array $searchConfig = [
        'nickname' => ['type' => 'like'],
        'username' => ['type' => 'like'],
        'email' => ['type' => 'like'],
        'phone' => ['type' => 'like'],
    ];
    protected array $noNeedLogin = [];

    public function getListByPage(Request $request): mixed
    {
        $pageSize = max(1, min(self::MAX_PAGE_SIZE, (int) $request->input('pageSize', self::DEFAULT_PAGE_SIZE)));
        $queryForm = $request->input('queryForm', []);

        $query = $this->buildBaseQuery();
        $this->handleSearchConditions($query, $this->normalizeSearchQuery($queryForm));

        $paginate = $query->orderBy('created_at', 'desc')->paginate($pageSize);
        $paginate->setCollection($paginate->getCollection()->map(function ($user) {
            return $this->transformUserForAdmin($user);
        }));

        return $this->dataByPage($paginate);
    }

    /**
     * 保存前台用户资料。
     * 后台仍沿用 1=正常 / 0=禁用 的交互协议，这里统一映射到库内 0/-1。
     */
    public function saveUser(Request $request)
    {
        $raw = $request->post();

        try {
            $params = v::input($raw, [
                'id' => v::optional(v::stringType()->notEmpty())->setName('用户ID'),
                'nickname' => v::stringType()->notEmpty()->length(1, 50)->setName('昵称'),
                'email' => v::optional(v::email()->length(1, 100))->setName('邮箱'),
                'gender' => v::optional(v::intVal()->in([0, 1, 2]))->setName('性别'),
                'birthday' => v::optional(v::date())->setName('生日'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
                'username' => v::optional(v::stringType()->length(4, 50))->setName('用户名'),
                'password' => v::optional(v::stringType()->length(6, 50)->regex('/^(?=.*[A-Za-z])(?=.*\d)(?=.*[@$!%*#?&])[A-Za-z\d@$!%*#?&]+$/'))->setName('密码'),
            ]);

            $hasUsername = isset($params['username']) && $params['username'] !== '';
            $hasPassword = isset($params['password']) && $params['password'] !== '';
            if ($hasUsername xor $hasPassword) {
                return $this->fail('用户名和密码必须同时提供');
            }
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $normalizedStatus = $this->normalizeRequestedStatus((int) $params['status']);

        try {
            if (!empty($params['id'])) {
                $user = UsersModel::find($params['id']);
                if (!$user) {
                    return $this->fail('用户不存在');
                }

                if (!empty($params['username']) && UsersModel::where('username', $params['username'])->where('id', '!=', $params['id'])->exists()) {
                    return $this->fail('用户名已存在');
                }

                if (!empty($params['email']) && UsersModel::where('email', $params['email'])->where('id', '!=', $params['id'])->exists()) {
                    return $this->fail('邮箱已存在');
                }

                $updateData = [
                    'nickname' => $params['nickname'],
                    'email' => $params['email'] ?? null,
                    'gender' => $params['gender'] ?? 0,
                    'birthday' => $params['birthday'] ?? null,
                    'status' => $normalizedStatus,
                ];

                if (!empty($params['username'])) {
                    $updateData['username'] = $params['username'];
                }

                if (!empty($params['password'])) {
                    $updateData['password'] = password_hash($params['password'], PASSWORD_DEFAULT);
                }

                $user->update($updateData);

                return $this->success('用户更新成功');
            }

            if (!empty($params['username']) && UsersModel::where('username', $params['username'])->exists()) {
                return $this->fail('用户名已存在');
            }

            if (!empty($params['email']) && UsersModel::where('email', $params['email'])->exists()) {
                return $this->fail('邮箱已存在');
            }

            $userData = [
                'nickname' => $params['nickname'],
                'email' => $params['email'] ?? null,
                'gender' => $params['gender'] ?? 0,
                'birthday' => $params['birthday'] ?? null,
                'status' => $normalizedStatus,
            ];

            if (!empty($params['username']) && !empty($params['password'])) {
                $userData['username'] = $params['username'];
                $userData['password'] = password_hash($params['password'], PASSWORD_DEFAULT);
            }

            UsersModel::create($this->accountService()->buildCreatePayload($userData));

            return $this->success('用户创建成功');
        } catch (\Throwable $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

    public function deleteUser(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('用户ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $user = UsersModel::find($params['id']);
            if (!$user) {
                return $this->fail('用户不存在');
            }

            $user->delete();

            return $this->success('用户删除成功');
        } catch (\Throwable $e) {
            return $this->fail('删除失败：' . $e->getMessage());
        }
    }

    public function toggleUserStatus(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('用户ID'),
                'status' => v::intVal()->in([0, 1])->setName('状态'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $user = UsersModel::find($params['id']);
            if (!$user) {
                return $this->fail('用户不存在');
            }

            $normalizedStatus = $this->normalizeRequestedStatus((int) $params['status']);
            $user->update(['status' => $normalizedStatus]);

            if ($normalizedStatus === UsersModel::STATUS_NORMAL) {
                $statusText = '启用';
                $msgText = '你的账号已被管理员恢复使用，现在可以继续正常登录和发帖。';
            } else {
                $statusText = '禁用';
                $msgText = '你的账号已被管理员禁用，如有疑问请联系平台管理员。';
            }

            MessageService::sendMessage('system', $params['id'], $msgText, 9);

            return $this->success('用户' . $statusText . '成功');
        } catch (\Throwable $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

    public function setAuthTags(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('用户ID'),
                'tag_ids' => v::arrayType()->setName('标签ID列表'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $user = UsersModel::find($params['id']);
        if (!$user) {
            return $this->fail('用户不存在');
        }

        $tagIds = array_values(array_unique(array_filter(array_map('strval', $params['tag_ids'] ?? []))));
        $validTagIds = empty($tagIds)
            ? []
            : AuthTagModel::whereIn('id', $tagIds)->pluck('id')->map(static fn ($id) => (string) $id)->toArray();

        UserAuthTagModel::where('user_id', $user->id)->delete();

        foreach ($validTagIds as $tagId) {
            UserAuthTagModel::create([
                'user_id' => $user->id,
                'tag_id' => $tagId,
            ]);
        }

        $user->load('authTagItems');

        return $this->success([
            'user_id' => (string) $user->id,
            'tag_ids' => $validTagIds,
            'auth_tags' => $user->auth_tags,
        ], '认证标签设置成功');
    }

    public function getHotUsers(Request $request): \support\Response
    {
        try {
            $users = UsersModel::with('authTagItems')
                ->select(['id', 'sn', 'nickname', 'avatar', 'introduction', 'created_at', 'status'])
                ->where('status', UsersModel::STATUS_NORMAL)
                ->orderBy('post_thumb_count', 'desc')
                ->orderBy('post_count', 'desc')
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($user) {
                    return $this->transformUserForAdmin($user);
                });

            return $this->success($users);
        } catch (\Throwable $e) {
            return $this->fail('获取热门用户失败：' . $e->getMessage());
        }
    }

    private function transformUserForAdmin($user)
    {
        $user->status = $this->displayStatus((int) $user->status);

        return $user;
    }

    private function normalizeSearchQuery(array $queryForm): array
    {
        if (array_key_exists('status', $queryForm) && $queryForm['status'] !== '' && $queryForm['status'] !== null) {
            $queryForm['status'] = $this->normalizeRequestedStatus((int) $queryForm['status']);
        }

        return $queryForm;
    }

    private function normalizeRequestedStatus(int $status): int
    {
        return $status === 1 ? UsersModel::STATUS_NORMAL : UsersModel::STATUS_DISABLED;
    }

    private function displayStatus(int $status): int
    {
        return UsersModel::isDisabledStatus($status) ? 0 : 1;
    }

    private function accountService(): UserAccountService
    {
        return new UserAccountService();
    }
}
