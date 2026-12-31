<?php

namespace app\service;

use app\model\UserLevelModel;
use app\model\UsersModel;
use RuntimeException;
use support\Db;

class UserLevelService
{
    public function getLevels()
    {
        return UserLevelModel::query()
            ->orderBy('level')
            ->get();
    }

    public function saveLevel(?string $id, array $payload): UserLevelModel
    {
        return Db::transaction(function () use ($id, $payload) {
            $levels = UserLevelModel::query()->orderBy('level')->lockForUpdate()->get();
            $minExperience = max(0, (int) $payload['min_experience']);

            if ($id !== null && $id !== '') {
                $level = $levels->firstWhere('id', $id);
                if (!$level) {
                    throw new RuntimeException('等级不存在');
                }

                $this->assertThreshold($levels, (int) $level->level, $minExperience);
                $level->update($this->buildPayload($payload, $minExperience));
            } else {
                $highest = $levels->last();
                $nextLevel = $highest ? (int) $highest->level + 1 : 1;
                $this->assertThreshold($levels, $nextLevel, $minExperience);

                $level = UserLevelModel::create(array_merge(
                    $this->buildPayload($payload, $minExperience),
                    ['level' => $nextLevel]
                ));
            }

            $this->recalculateAllUsers();

            return $level->fresh();
        });
    }

    public function deleteLevel(string $id): void
    {
        Db::transaction(function () use ($id) {
            $levels = UserLevelModel::query()->orderBy('level')->lockForUpdate()->get();
            $level = $levels->firstWhere('id', $id);
            if (!$level) {
                throw new RuntimeException('等级不存在');
            }

            if ((int) $level->level === 1) {
                throw new RuntimeException('第 1 级是系统基础等级，不能删除');
            }

            if ((string) $levels->last()?->id !== (string) $level->id) {
                throw new RuntimeException('只能删除当前最高等级，避免等级编号断层');
            }

            $level->delete();
            $this->recalculateAllUsers();
        });
    }

    public function resolveLevel(int $experience): ?UserLevelModel
    {
        return UserLevelModel::query()
            ->where('min_experience', '<=', max(0, $experience))
            ->orderByDesc('min_experience')
            ->orderByDesc('level')
            ->first();
    }

    public function getGrowth(UsersModel $user): array
    {
        $experience = max(0, (int) ($user->experience ?? 0));
        $levels = $this->getLevels();
        $current = $levels
            ->filter(static fn ($level) => (int) $level->min_experience <= $experience)
            ->last() ?? $levels->first();

        if (!$current) {
            throw new RuntimeException('用户等级尚未配置');
        }

        $next = $levels->first(static fn ($level) => (int) $level->min_experience > $experience);
        $currentMin = (int) $current->min_experience;
        $nextMin = $next ? (int) $next->min_experience : null;
        $progress = $nextMin === null
            ? 100
            : round((($experience - $currentMin) / max(1, $nextMin - $currentMin)) * 100, 2);

        return [
            'experience' => $experience,
            'level' => $this->formatLevel($current),
            'current_level_experience' => $currentMin,
            'next_level_experience' => $nextMin,
            'remaining_experience' => $nextMin === null ? 0 : max(0, $nextMin - $experience),
            'progress_percent' => min(100, max(0, $progress)),
            'is_max_level' => $nextMin === null,
        ];
    }

    public function recalculateAllUsers(): void
    {
        $levels = $this->getLevels();
        if ($levels->isEmpty()) {
            throw new RuntimeException('至少需要保留一个用户等级');
        }

        UsersModel::query()
            ->select(['id', 'experience', 'level_id'])
            ->orderBy('id')
            ->chunkById(500, function ($users) use ($levels) {
                foreach ($users as $user) {
                    $target = $levels
                        ->filter(static fn ($level) => (int) $level->min_experience <= (int) $user->experience)
                        ->last() ?? $levels->first();

                    if ((string) $user->level_id !== (string) $target->id) {
                        UsersModel::where('id', $user->id)->update(['level_id' => (string) $target->id]);
                    }
                }
            }, 'id');
    }

    public function formatLevel(UserLevelModel $level): array
    {
        return [
            'id' => (string) $level->id,
            'level' => (int) $level->level,
            'name' => (string) $level->name,
            'min_experience' => (int) $level->min_experience,
            'color' => (string) ($level->color ?: '#8c8c8c'),
            'icon' => (string) ($level->icon ?: ''),
        ];
    }

    private function assertThreshold($levels, int $levelNumber, int $minExperience): void
    {
        if ($levelNumber === 1 && $minExperience !== 0) {
            throw new RuntimeException('第 1 级必须从 0 成长值开始');
        }

        $previous = $levels->firstWhere('level', $levelNumber - 1);
        if ($previous && $minExperience <= (int) $previous->min_experience) {
            throw new RuntimeException('起始成长值必须大于上一级门槛');
        }

        $next = $levels->firstWhere('level', $levelNumber + 1);
        if ($next && $minExperience >= (int) $next->min_experience) {
            throw new RuntimeException('起始成长值必须小于下一级门槛');
        }
    }

    private function buildPayload(array $payload, int $minExperience): array
    {
        $name = trim((string) $payload['name']);
        if ($name === '') {
            throw new RuntimeException('等级名称不能为空');
        }

        return [
            'name' => $name,
            'min_experience' => $minExperience,
            'color' => strtolower(trim((string) ($payload['color'] ?? '#8c8c8c'))),
            'icon' => trim((string) ($payload['icon'] ?? '')),
            'description' => trim((string) ($payload['description'] ?? '')),
        ];
    }
}
