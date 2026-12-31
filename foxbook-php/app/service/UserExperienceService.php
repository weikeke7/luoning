<?php

namespace app\service;

use app\model\UserExperienceDailyModel;
use app\model\UserExperienceLogModel;
use app\model\UserExperienceRuleModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class UserExperienceService
{
    public const SCENE_PUBLISH_POST = 'publish_post';
    public const SCENE_PUBLISH_COMMENT = 'publish_comment';
    public const SCENE_RECEIVE_POST_LIKE = 'receive_post_like';
    public const SCENE_RECEIVE_POST_FAVORITE = 'receive_post_favorite';
    public const SCENE_ADMIN_ADJUST = 'admin_adjust';

    public function award(
        string $userId,
        string $scene,
        string $bizType,
        string $bizId,
        ?string $actorUserId = null
    ): array {
        return Db::transaction(function () use ($userId, $scene, $bizType, $bizId, $actorUserId) {
            $user = UsersModel::where('id', $userId)->lockForUpdate()->first();
            if (!$user) {
                return ['changed' => false, 'reason' => 'user_not_found'];
            }

            $eventKey = $this->buildEventKey($scene, $userId, $bizType, $bizId, $actorUserId);
            if (UserExperienceLogModel::where('event_key', $eventKey)->exists()) {
                return ['changed' => false, 'reason' => 'duplicate'];
            }

            $rule = UserExperienceRuleModel::where('scene', $scene)->first();
            if (!$rule || (int) $rule->status !== 1 || (int) $rule->experience <= 0) {
                return ['changed' => false, 'reason' => 'rule_disabled'];
            }

            $daily = $this->getDailyStatForUpdate($userId, $scene);
            $reward = (int) $rule->experience;
            if ((int) $rule->daily_limit_count > 0
                && (int) $daily->reward_count >= (int) $rule->daily_limit_count) {
                return ['changed' => false, 'reason' => 'daily_count_limit'];
            }

            if ((int) $rule->daily_limit_experience > 0
                && (int) $daily->reward_experience + $reward > (int) $rule->daily_limit_experience) {
                return ['changed' => false, 'reason' => 'daily_experience_limit'];
            }

            $log = $this->applyChange($user, $reward, [
                'rule_id' => (string) $rule->id,
                'scene' => $scene,
                'biz_type' => $bizType,
                'biz_id' => $bizId,
                'actor_user_id' => $actorUserId,
                'event_key' => $eventKey,
                'remark' => (string) $rule->name,
            ]);

            $daily->increment('reward_count');
            $daily->increment('reward_experience', $reward);

            return ['changed' => true, 'log' => $log];
        });
    }

    public function revoke(
        string $userId,
        string $scene,
        string $bizType,
        string $bizId,
        ?string $actorUserId = null
    ): array {
        $eventKey = $this->buildEventKey($scene, $userId, $bizType, $bizId, $actorUserId);
        $original = UserExperienceLogModel::where('event_key', $eventKey)->first();

        return $original
            ? $this->revokeLog((string) $original->id)
            : ['changed' => false, 'reason' => 'original_not_found'];
    }

    public function revokeBusinessRewards(string $bizType, array|string $bizIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            (array) $bizIds
        ))));

        if ($ids === []) {
            return 0;
        }

        $logIds = UserExperienceLogModel::query()
            ->where('change_value', '>', 0)
            ->where('biz_type', $bizType)
            ->whereIn('biz_id', $ids)
            ->pluck('id')
            ->map(static fn ($id) => (string) $id)
            ->all();

        $count = 0;
        foreach ($logIds as $logId) {
            if (($this->revokeLog($logId)['changed'] ?? false) === true) {
                $count++;
            }
        }

        return $count;
    }

    public function adjust(string $userId, int $changeValue, string $adminId, string $remark): array
    {
        if ($changeValue === 0) {
            throw new RuntimeException('成长值调整数量不能为 0');
        }

        $remark = trim($remark);
        if ($remark === '') {
            throw new RuntimeException('请填写调整原因');
        }

        return Db::transaction(function () use ($userId, $changeValue, $adminId, $remark) {
            $user = UsersModel::where('id', $userId)->lockForUpdate()->first();
            if (!$user) {
                throw new RuntimeException('用户不存在');
            }

            $log = $this->applyChange($user, $changeValue, [
                'rule_id' => null,
                'scene' => self::SCENE_ADMIN_ADJUST,
                'biz_type' => 'admin',
                'biz_id' => $adminId,
                'actor_user_id' => null,
                'event_key' => self::SCENE_ADMIN_ADJUST . ':' . bin2hex(random_bytes(16)),
                'operator_admin_id' => $adminId,
                'remark' => $remark,
            ]);

            return ['changed' => true, 'log' => $log];
        });
    }

    public function buildEventKey(
        string $scene,
        string $userId,
        string $bizType,
        string $bizId,
        ?string $actorUserId = null
    ): string {
        return implode(':', [
            trim($scene),
            trim($userId),
            trim($bizType),
            trim($bizId),
            trim((string) $actorUserId),
        ]);
    }

    private function revokeLog(string $logId): array
    {
        return Db::transaction(function () use ($logId) {
            $original = UserExperienceLogModel::where('id', $logId)->lockForUpdate()->first();
            if (!$original || (int) $original->change_value <= 0) {
                return ['changed' => false, 'reason' => 'original_not_found'];
            }

            if (UserExperienceLogModel::where('reversal_of_id', $original->id)->exists()) {
                return ['changed' => false, 'reason' => 'already_reversed'];
            }

            $user = UsersModel::where('id', $original->user_id)->lockForUpdate()->first();
            if (!$user) {
                return ['changed' => false, 'reason' => 'user_not_found'];
            }

            $log = $this->applyChange($user, -((int) $original->change_value), [
                'rule_id' => $original->rule_id,
                'scene' => (string) $original->scene,
                'biz_type' => (string) $original->biz_type,
                'biz_id' => (string) $original->biz_id,
                'actor_user_id' => $original->actor_user_id,
                'event_key' => 'revoke:' . (string) $original->id,
                'reversal_of_id' => (string) $original->id,
                'remark' => '关联业务已撤销',
            ]);

            return ['changed' => true, 'log' => $log];
        });
    }

    private function applyChange(UsersModel $user, int $requestedChange, array $context): UserExperienceLogModel
    {
        $before = max(0, (int) ($user->experience ?? 0));
        $after = max(0, $before + $requestedChange);
        $actualChange = $after - $before;
        $level = (new UserLevelService())->resolveLevel($after);
        if (!$level) {
            throw new RuntimeException('用户等级尚未配置');
        }

        $log = UserExperienceLogModel::create(array_merge($context, [
            'user_id' => (string) $user->id,
            'change_value' => $actualChange,
            'before_value' => $before,
            'after_value' => $after,
        ]));

        $user->update([
            'experience' => $after,
            'level_id' => (string) $level->id,
        ]);

        return $log->fresh(['user', 'rule']);
    }

    private function getDailyStatForUpdate(string $userId, string $scene): UserExperienceDailyModel
    {
        $statDate = date('Y-m-d');
        $daily = UserExperienceDailyModel::where('user_id', $userId)
            ->where('scene', $scene)
            ->where('stat_date', $statDate)
            ->lockForUpdate()
            ->first();

        if ($daily) {
            return $daily;
        }

        return UserExperienceDailyModel::create([
            'user_id' => $userId,
            'scene' => $scene,
            'stat_date' => $statDate,
            'reward_count' => 0,
            'reward_experience' => 0,
        ]);
    }
}
