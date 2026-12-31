<?php

namespace app\service;

use app\model\UserFollowModel;
use app\model\UsersModel;
use support\Db;

/**
 * 用户关注关系与主页统计。
 *
 * 关系表是关注事实的唯一真源；用户表上的 follow_count / fans_count 是供列表和
 * 用户详情直接读取的缓存。写操作必须在同一事务内同时维护关系与受影响的两个计数，
 * 否则个人主页会长期显示旧数字。
 */
class UserFollowService
{
    /**
     * 按关注关系实时统计，避免读取到历史遗留的缓存值。
     */
    public function countsFor(string $userId): array
    {
        return [
            'follow_count' => (int) UserFollowModel::where('user_id', $userId)->count(),
            'fans_count' => (int) UserFollowModel::where('follow_user_id', $userId)->count(),
        ];
    }

    /**
     * 关注用户。重复请求不会重复插入关系或增加计数。
     */
    public function follow(string $userId, string $followUserId): array
    {
        if ($userId === $followUserId) {
            return ['status' => 'self'];
        }

        return Db::transaction(function () use ($userId, $followUserId) {
            $users = UsersModel::whereIn('id', [$userId, $followUserId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $follower = $users->get($userId);
            $followed = $users->get($followUserId);

            if (!$follower) {
                return ['status' => 'user_not_found'];
            }
            if (!$followed) {
                return ['status' => 'target_not_found'];
            }

            $relation = UserFollowModel::where('user_id', $userId)
                ->where('follow_user_id', $followUserId)
                ->lockForUpdate()
                ->first();
            $created = false;

            if (!$relation) {
                UserFollowModel::create([
                    'user_id' => $userId,
                    'follow_user_id' => $followUserId,
                ]);
                $created = true;
            }

            // 以关系表为准回写缓存，顺带修复旧版本留下的不一致数据。
            $counts = $this->syncCounters($follower, $followed);

            return [
                'status' => $created ? 'followed' : 'already_following',
                'counts' => $counts,
            ];
        });
    }

    /**
     * 取消关注用户。重复取消不会误减计数。
     */
    public function unfollow(string $userId, string $followUserId): array
    {
        if ($userId === $followUserId) {
            return ['status' => 'self'];
        }

        return Db::transaction(function () use ($userId, $followUserId) {
            $users = UsersModel::whereIn('id', [$userId, $followUserId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $follower = $users->get($userId);
            $followed = $users->get($followUserId);

            if (!$follower) {
                return ['status' => 'user_not_found'];
            }
            if (!$followed) {
                return ['status' => 'target_not_found'];
            }

            $relation = UserFollowModel::where('user_id', $userId)
                ->where('follow_user_id', $followUserId)
                ->lockForUpdate()
                ->first();
            $deleted = false;

            if ($relation) {
                $relation->delete();
                $deleted = true;
            }

            $counts = $this->syncCounters($follower, $followed);

            return [
                'status' => $deleted ? 'unfollowed' : 'not_following',
                'counts' => $counts,
            ];
        });
    }

    /**
     * 关注某人的用户列表（对方主页的“关注”）。
     */
    public function following(string $userId, int $page, int $pageSize)
    {
        $paginate = UserFollowModel::query()
            ->with(['followedUser.authTagItems'])
            ->where('user_id', $userId)
            ->whereHas('followedUser', static function ($query) {
                $query->where('status', UsersModel::STATUS_NORMAL);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($pageSize, ['*'], 'page', $page);

        $paginate->setCollection($paginate->getCollection()->map(function ($relation) {
            return $this->formatRelation($relation, $relation->followedUser);
        }));

        return $paginate;
    }

    /**
     * 某人的粉丝列表（对方主页的“粉丝”）。
     */
    public function fans(string $userId, int $page, int $pageSize)
    {
        $paginate = UserFollowModel::query()
            ->with(['follower.authTagItems'])
            ->where('follow_user_id', $userId)
            ->whereHas('follower', static function ($query) {
                $query->where('status', UsersModel::STATUS_NORMAL);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($pageSize, ['*'], 'page', $page);

        $paginate->setCollection($paginate->getCollection()->map(function ($relation) {
            return $this->formatRelation($relation, $relation->follower);
        }));

        return $paginate;
    }

    /**
     * 只暴露列表展示需要的公开资料，不能把手机号、邮箱等用户隐私带出去。
     */
    private function formatRelation(UserFollowModel $relation, UsersModel $user): array
    {
        return [
            'relation_id' => (string) $relation->id,
            'created_at' => (int) ($relation->created_at ?? 0),
            'user' => [
                'id' => (string) $user->id,
                'sn' => (string) $user->sn,
                'nickname' => (string) $user->nickname,
                'avatar' => (string) ($user->avatar ?? ''),
                'introduction' => (string) ($user->introduction ?? ''),
                'auth_tags' => $user->auth_tags,
            ],
        ];
    }

    private function syncCounters(UsersModel $follower, UsersModel $followed): array
    {
        $follower->follow_count = (int) UserFollowModel::where('user_id', $follower->id)->count();
        $followed->fans_count = (int) UserFollowModel::where('follow_user_id', $followed->id)->count();

        if ($follower->isDirty('follow_count')) {
            $follower->save();
        }
        if ($followed->isDirty('fans_count')) {
            $followed->save();
        }

        return [
            'follow_count' => (int) $follower->follow_count,
            'fans_count' => (int) $followed->fans_count,
        ];
    }
}
