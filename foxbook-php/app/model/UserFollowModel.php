<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\model;

class UserFollowModel extends BaseModel
{
    protected $table = 'user_follow';

    /**
     * 关注关系中的发起人。
     */
    public function follower()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    /**
     * 关注关系中的被关注人。
     */
    public function followedUser()
    {
        return $this->belongsTo(UsersModel::class, 'follow_user_id');
    }

    /**
     * 检查用户是否已关注某个用户
     */
    public static function isFollowing($userId, $followUserId)
    {
        return self::where('user_id', $userId)
            ->where('follow_user_id', $followUserId)
            ->exists();
    }

    /**
     * 检查两个用户是否互相关注
     */
    public static function isMutualFollowing($userId, $followUserId)
    {
        // 检查用户A是否关注用户B
        $userFollowsTarget = self::isFollowing($userId, $followUserId);
        
        // 检查用户B是否关注用户A
        $targetFollowsUser = self::isFollowing($followUserId, $userId);
        
        return $userFollowsTarget && $targetFollowsUser;
    }
}
