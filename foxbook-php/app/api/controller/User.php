<?php

/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\api\controller;

use support\Request;
use support\Response;
use app\model\UsersModel;
use app\model\UserFollowModel;
use app\model\MessageModel;
use app\service\MessageService;
use app\service\RegionService;
use app\service\UserFollowService;
use app\service\UserLevelService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;

/**
 * 用户控制器
 */
class User extends BaseApi
{

    //获取用户信息
    public function getInfo(Request $request): Response
    {
        $userId = $this->getUserId();

        // 查询用户信息
        $user = UsersModel::with('authTagItems')->find($userId);

        if (!$user) {
            return $this->fail('用户不存在',2001);
        }

        $userData = $user->toArray();
        $userData = array_merge($userData, (new UserFollowService())->countsFor($userId));
        $userData['level_growth'] = (new UserLevelService())->getGrowth($user);

        return $this->success($userData);
    }

    //更新用户信息
    public function updateProfile(Request $request): Response
    {
        $params = $request->post();
        $field = trim((string) ($params['field'] ?? ''));
        if ($field === '' || !array_key_exists('value', $params)) {
            return $this->fail('字段名和字段值不能为空');
        }

        $value = $params['value'];
        $userId = $this->getUserId();

        // 定义允许更新的字段；用户ID（sn）创建后不可修改
        $allowedFields = ['nickname', 'avatar', 'background_image', 'phone', 'email', 'gender', 'birthday', 'region', 'introduction'];

        if (!in_array($field, $allowedFields, true)) {
            return $this->fail('不允许更新该字段');
        }

        // 查询用户信息
        $user = UsersModel::with('authTagItems')->find($userId);
        if (!$user) {
            return $this->fail('用户不存在');
        }

        switch ($field) {
            case 'nickname':
                $value = trim((string) $value);
                if (mb_strlen($value) < 2 || mb_strlen($value) > 24) {
                    return $this->fail('昵称长度应为2-24个字符');
                }
                break;
            case 'avatar':
                $value = trim((string) $value);
                if ($value === '' || mb_strlen($value) > 255) {
                    return $this->fail('头像地址格式不正确');
                }
                break;
            case 'background_image':
                $value = trim((string) $value);
                if (mb_strlen($value) > 255) {
                    return $this->fail('背景图地址格式不正确');
                }
                // 传空字符串表示恢复默认背景
                $value = $value === '' ? null : $value;
                break;
            case 'phone':
                $value = trim((string) $value);
                if ($value === '' || mb_strlen($value) > 20) {
                    return $this->fail('手机号格式不正确');
                }
                if (UsersModel::where('phone', $value)->where('id', '!=', $userId)->exists()) {
                    return $this->fail('手机号已被其他用户使用');
                }
                break;
            case 'email':
                $value = trim((string) $value);
                if (mb_strlen($value) > 20 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return $this->fail('邮箱格式不正确');
                }
                if (UsersModel::where('email', $value)->where('id', '!=', $userId)->exists()) {
                    return $this->fail('邮箱已被其他用户使用');
                }
                break;
            case 'gender':
                $gender = filter_var($value, FILTER_VALIDATE_INT);
                if ($gender === false || !in_array($gender, [0, 1, 2], true)) {
                    return $this->fail('性别参数不正确');
                }
                $value = $gender;
                break;
            case 'birthday':
                $value = trim((string) $value);
                $birthday = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$birthday || $birthday->format('Y-m-d') !== $value || $birthday > new \DateTimeImmutable('today')) {
                    return $this->fail('生日格式不正确');
                }
                break;
            case 'region':
                $regionCode = trim((string) ($params['region_code'] ?? ''));
                $value = (new RegionService())->getRegionName($regionCode);
                break;
            case 'introduction':
                $value = trim((string) $value);
                if (mb_strlen($value) > 100) {
                    return $this->fail('个人简介长度不能超过100个字符');
                }
                $value = $value === '' ? null : $value;
                break;
        }

        // 更新用户信息
        $user->$field = $value;
        $user->save();

        $user = $user->fresh();
        $user->load('authTagItems');
        $userData = $user->toArray();
        $userData['level_growth'] = (new UserLevelService())->getGrowth($user);

        return $this->success($userData, '更新成功');
    }

//    保存用户信息
    public function saveInfo(Request $request): Response
    {
        try {
            $params = v::input($request->post(), [
                'nickname' => v::optional(v::stringType()->length(2, 24))->setName('昵称'),
                'avatar' => v::optional(v::stringType()->length(1, 255))->setName('头像'),
                'phone' => v::optional(v::stringType()->length(1, 20))->setName('手机号'),
                'email' => v::optional(v::email()->length(1, 20))->setName('邮箱'),
                'gender' => v::optional(v::intType()->between(0, 2))->setName('性别'),
                'birthday' => v::optional(v::date('Y-m-d'))->setName('生日'),
                'region_code' => v::optional(v::stringType()->regex('/^(?:\d{2}|\d{4}|\d{6}|\d{9}|\d{12})$/'))->setName('地区编码'),
                'introduction' => v::optional(v::stringType()->length(1, 100))->setName('个人简介')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();

        // 查询用户信息
        $user = UsersModel::find($userId);
        if (!$user) {
            return $this->fail('用户不存在', 2001);
        }

        if (!empty($params['region_code'])) {
            $params['region'] = (new RegionService())->getRegionName((string) $params['region_code']);
        }
        unset($params['region_code']);

        // 检查手机号是否已被其他用户使用
        if (isset($params['phone']) && $params['phone']) {
            $existingUser = UsersModel::where('phone', $params['phone'])
                ->where('id', '!=', $userId)
                ->first();
            if ($existingUser) {
                return $this->fail('手机号已被其他用户使用');
            }
        }

        // 检查邮箱是否已被其他用户使用
        if (isset($params['email']) && $params['email']) {
            $existingUser = UsersModel::where('email', $params['email'])
                ->where('id', '!=', $userId)
                ->first();
            if ($existingUser) {
                return $this->fail('邮箱已被其他用户使用');
            }
        }

        // 更新用户信息
        foreach ($params as $field => $value) {
            if ($value !== null) {
                $user->$field = $value;
            }
        }

        // 保存更新
        if ($user->save()) {
            return $this->success($user, '用户信息更新成功');
        } else {
            return $this->fail('用户信息更新失败');
        }
    }

    // 关注用户
    public function follow(Request $request): Response
    {
        try {
            $params = v::input($request->post(), [
                'follow_user_id' => v::notEmpty()->setName('被关注用户ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();
        $followUserId = $params['follow_user_id'];

        // 检查被关注用户是否存在
        $followUser = UsersModel::find($followUserId);
        if (!$followUser) {
            return $this->fail('用户不存在');
        }

        // 不能关注自己
        if ($userId === $followUserId) {
            return $this->fail('不能关注自己');
        }

        // 检查是否已经关注
        if (UserFollowModel::isFollowing($userId, $followUserId)) {
            return $this->fail('已经关注该用户');
        }

        $result = (new UserFollowService())->follow($userId, $followUserId);
        if ($result['status'] === 'followed') {
            MessageService::sendMessage(
                $userId,
                $followUserId,
                '关注了你',
                MessageModel::TYPE_FOLLOW
            );

            return $this->success([
                'is_following' => true,
                'counts' => $result['counts'] ?? null,
            ], '关注成功');
        }

        if ($result['status'] === 'already_following') {
            return $this->fail('已经关注该用户');
        }

        return $this->fail($result['status'] === 'target_not_found' ? '用户不存在' : '关注失败');
    }

    // 取消关注用户
    public function unfollow(Request $request): Response
    {
        try {
            $params = v::input($request->post(), [
                'follow_user_id' => v::notEmpty()->setName('被关注用户ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId();
        $followUserId = $params['follow_user_id'];

        $result = (new UserFollowService())->unfollow($userId, $followUserId);
        if ($result['status'] === 'unfollowed') {
            return $this->success([
                'is_following' => false,
                'counts' => $result['counts'] ?? null,
            ], '取消关注成功');
        }

        if ($result['status'] === 'not_following') {
            return $this->fail('未关注该用户');
        }

        return $this->fail($result['status'] === 'target_not_found' ? '用户不存在' : '取消关注失败');
    }

    // 检查关注状态
    public function checkFollowStatus(Request $request): Response
    {
        try {
            $params = v::input($request->get(), [
                'follow_user_id' => v::notEmpty()->setName('被关注用户ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $this->getUserId(false);
        $followUserId = $params['follow_user_id'];

        $isFollowing = UserFollowModel::isFollowing($userId, $followUserId);
        $isMutualFollowing = UserFollowModel::isMutualFollowing($userId, $followUserId);

        return $this->success([
            'is_following' => $isFollowing,
            'is_mutual_following' => $isMutualFollowing,
            'follow_user_id' => $followUserId
        ]);
    }

    // 通过用户ID获取用户信息
    public function getUserById(Request $request): Response
    {
        try {
            $params = v::input($request->get(), [
                'user_id' => v::notEmpty()->setName('用户ID')
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $userId = $params['user_id'];

        // 查询用户信息
        $user = UsersModel::find($userId);

        if (!$user) {
            return $this->fail('用户不存在');
        }

        // 统计信息以关注关系表为准，避免返回用户表中的旧缓存。
        $userData = $user->toArray();
        $userData = array_merge($userData, (new UserFollowService())->countsFor($userId));
        $userData['level_growth'] = (new UserLevelService())->getGrowth($user);

        return $this->success($userData);
    }

    /**
     * 获取某用户关注的人。
     */
    public function getFollowingList(Request $request): Response
    {
        $viewerId = $this->getUserId();
        try {
            $params = v::input($request->get(), [
                'user_id' => v::stringType()->notEmpty()->setName('用户ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        // 关注与粉丝关系属于个人隐私，只允许账号本人查看。
        if ((string) $params['user_id'] !== (string) $viewerId) {
            return $this->fail('只能查看自己的关注和粉丝', 403);
        }

        $page = max(1, (int) $request->input('page', 1));
        $pageSize = max(1, min(50, (int) $request->input('pageSize', 20)));
        $paginate = (new UserFollowService())->following((string) $params['user_id'], $page, $pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 获取某用户的粉丝。
     */
    public function getFansList(Request $request): Response
    {
        $viewerId = $this->getUserId();
        try {
            $params = v::input($request->get(), [
                'user_id' => v::stringType()->notEmpty()->setName('用户ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        // 关注与粉丝关系属于个人隐私，只允许账号本人查看。
        if ((string) $params['user_id'] !== (string) $viewerId) {
            return $this->fail('只能查看自己的关注和粉丝', 403);
        }

        $page = max(1, (int) $request->input('page', 1));
        $pageSize = max(1, min(50, (int) $request->input('pageSize', 20)));
        $paginate = (new UserFollowService())->fans((string) $params['user_id'], $page, $pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 获取热门用户列表
     * @param Request $request
     * @return Response
     */
    public function getHotUsers(Request $request): Response
    {

        try {
            // 获取热门用户，按粉丝数排序
            $users = UsersModel::with('authTagItems')
                ->select(['id', 'sn', 'nickname', 'avatar', 'introduction', 'created_at'])
                ->where('status', 1)
                ->orderBy('post_thumb_count', 'desc')
                ->orderBy('post_count', 'desc')
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get();
            return $this->success($users);
            
        } catch (\Exception $e) {
            return $this->fail('获取热门用户失败：' . $e->getMessage());
        }
    }
}
