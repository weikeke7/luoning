<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\model;

class PlatformConfigModel extends BaseModel
{
    protected $table = 'platform_config';

    protected $casts = [
        'value' => 'array',
    ];

    public static function getConfig(string $configKey)
    {
        return self::where(['key' => $configKey])->value('value');
    }

    public static function getAllConfigs()
    {
        return self::orderBy('created_at')
            ->get();
    }
}
