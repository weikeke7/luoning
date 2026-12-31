<?php

namespace app\service;

use app\model\RegionModel;
use support\exception\BusinessException;

class RegionService
{
    public const ROOT_PARENT_CODE = '0';
    public const MAX_LEVEL = 5;

    /**
     * 获取指定父级的直属地区，并标记是否还有可选下级。
     */
    public function getChildren(string $parentCode): array
    {
        $regions = RegionModel::query()
            ->where('parent_code', $parentCode)
            ->where('status', 1)
            ->orderBy('region_code')
            ->get(['region_code', 'region_name', 'region_level']);

        if ($regions->isEmpty()) {
            return [];
        }

        $regionCodes = $regions->pluck('region_code')->map(static fn ($code) => (string) $code)->all();
        $parentCodes = RegionModel::query()
            ->whereIn('parent_code', $regionCodes)
            ->where('status', 1)
            ->distinct()
            ->pluck('parent_code')
            ->map(static fn ($code) => (string) $code)
            ->all();
        $hasChildren = array_fill_keys($parentCodes, true);

        return $regions->map(static function (RegionModel $region) use ($hasChildren): array {
            $regionCode = (string) $region->region_code;

            return [
                'value' => $regionCode,
                'label' => (string) $region->region_name,
                'level' => (int) $region->region_level,
                'has_children' => isset($hasChildren[$regionCode]),
            ];
        })->values()->all();
    }

    /**
     * 后端根据最终编码还原完整名称，用户表只保存可信的名称文本。
     */
    public function getRegionName(string $regionCode): string
    {
        if (!$this->isValidCode($regionCode) || $regionCode === self::ROOT_PARENT_CODE) {
            throw new BusinessException('地区编码格式不正确', 400);
        }

        $path = [];
        $visited = [];
        $currentCode = $regionCode;

        for ($i = 0; $i < self::MAX_LEVEL && $currentCode !== self::ROOT_PARENT_CODE; $i++) {
            if (isset($visited[$currentCode])) {
                throw new BusinessException('地区层级数据异常', 400);
            }
            $visited[$currentCode] = true;

            $region = RegionModel::query()
                ->where('region_code', $currentCode)
                ->where('status', 1)
                ->first(['region_code', 'region_name', 'parent_code', 'region_level']);
            if (!$region) {
                throw new BusinessException('所选地区不存在或已停用', 400);
            }

            array_unshift($path, [
                'name' => (string) $region->region_name,
                'level' => (int) $region->region_level,
            ]);
            $currentCode = (string) $region->parent_code;
        }

        if ($currentCode !== self::ROOT_PARENT_CODE || !$path) {
            throw new BusinessException('地区层级数据异常', 400);
        }

        foreach ($path as $index => $item) {
            if ($item['level'] !== $index + 1) {
                throw new BusinessException('地区层级数据异常', 400);
            }
        }

        return implode('', array_column($path, 'name'));
    }

    public function isValidCode(string $regionCode): bool
    {
        return (bool) preg_match('/^(?:0|\d{2}|\d{4}|\d{6}|\d{9}|\d{12})$/', $regionCode);
    }
}
