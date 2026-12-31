<?php

namespace app\service;

use app\model\PlatformConfigModel;

class PlatformConfigService
{
    public const SITE_SETTINGS_KEY = 'site_settings';
    public const ALIYUN_DIRECT_MAIL_KEY = 'aliyun_direct_mail';
    public const ANNOUNCEMENT_KEY = 'announcement';

    public function getConfigPayload(string $key): ?array
    {
        $meta = $this->getConfigMeta($key);
        if ($meta === null) {
            return null;
        }

        $record = PlatformConfigModel::where('key', $key)->first();
        $value = $this->mergeDefaults($key, $record?->value);

        if ($key === self::ALIYUN_DIRECT_MAIL_KEY) {
            $value = $this->normalizeAliyunDirectMailSettings($value);
        }
        if ($key === self::ANNOUNCEMENT_KEY) {
            $value = $this->normalizeAnnouncementSettings($value);
        }

        return [
            'id' => $record?->id,
            'name' => $record?->name ?: $meta['name'],
            'key' => $key,
            'value' => $value,
        ];
    }

    public function saveConfig(string $key, string $name, array $value): PlatformConfigModel
    {
        $record = PlatformConfigModel::firstOrNew(['key' => $key]);
        $meta = $this->getConfigMeta($key);

        if ($key === self::ANNOUNCEMENT_KEY) {
            $value = $this->normalizeAnnouncementSettings($value);
            if ($value['enabled'] && $value['title'] === '') {
                throw new \InvalidArgumentException('启用公告时，公告标题不能为空');
            }
            if (mb_strlen($value['title']) > 50) {
                throw new \InvalidArgumentException('公告标题不能超过50个字');
            }
            if ($value['enabled'] && $value['content'] === '') {
                throw new \InvalidArgumentException('启用公告时，公告内容不能为空');
            }
            if (mb_strlen($value['content']) > 1000) {
                throw new \InvalidArgumentException('公告内容不能超过1000个字');
            }
        }

        $record->name = trim($name) !== '' ? $name : ($meta['name'] ?? $key);
        $record->key = $key;
        $record->value = $value;
        $record->save();

        return $record->fresh();
    }

    public function getSiteSettings(): array
    {
        $site = $this->getConfigPayload(self::SITE_SETTINGS_KEY)['value'] ?? $this->getSiteDefaults();
        $site['title'] = trim((string) ($site['title'] ?? '')) ?: $this->getSiteDefaults()['title'];
        $site['subtitle'] = trim((string) ($site['subtitle'] ?? '')) ?: $this->getSiteDefaults()['subtitle'];
        $site['description'] = trim((string) ($site['description'] ?? '')) ?: $this->getSiteDefaults()['description'];
        $site['logo'] = trim((string) ($site['logo'] ?? '')) ?: $this->getSiteDefaults()['logo'];
        $site['icp'] = trim((string) ($site['icp'] ?? ''));
        $site['logo_url'] = $this->resolveFileUrl($site['logo']);

        return $site;
    }

    public function getPublicSiteSettings(): array
    {
        $site = $this->getSiteSettings();

        return [
            'title' => $site['title'],
            'subtitle' => $site['subtitle'],
            'description' => $site['description'],
            'logo' => $site['logo'],
            'logo_url' => $site['logo_url'],
            'icp' => $site['icp'],
            'announcement' => $this->getAnnouncementSettings(),
        ];
    }

    public function getAnnouncementSettings(): array
    {
        $payload = $this->getConfigPayload(self::ANNOUNCEMENT_KEY);
        $config = $this->normalizeAnnouncementSettings($payload['value'] ?? []);
        if ($config['title'] === '') {
            $config['title'] = '站点公告';
        }
        // 未填写内容时即使误开了开关也不下发展示，避免小程序出现空白公告条
        if ($config['content'] === '') {
            $config['enabled'] = false;
        }

        return $config;
    }

    public function getAliyunDirectMailSettings(): array
    {
        $config = $this->getConfigPayload(self::ALIYUN_DIRECT_MAIL_KEY)['value'] ?? [];

        return $this->normalizeAliyunDirectMailSettings($config);
    }

    private function getConfigMeta(string $key): ?array
    {
        return match ($key) {
            self::SITE_SETTINGS_KEY => [
                'name' => '站点配置',
                'defaults' => $this->getSiteDefaults(),
            ],
            self::ANNOUNCEMENT_KEY => [
                'name' => '公告配置',
                'defaults' => $this->getAnnouncementDefaults(),
            ],
            self::ALIYUN_DIRECT_MAIL_KEY => [
                'name' => '阿里云邮件推送配置',
                'defaults' => $this->getAliyunDirectMailDefaults(),
            ],
            'wechat_mnp' => [
                'name' => '微信小程序配置',
                'defaults' => [
                    'app_id' => '',
                    'secret' => '',
                    'token' => '',
                    'aes_key' => '',
                ],
            ],
            'aliyun_oss' => [
                'name' => '阿里云OSS配置',
                'defaults' => [
                    'accessKeyId' => '',
                    'accessKeySecret' => '',
                    'regionId' => '',
                    'bucket' => '',
                ],
            ],
            default => null,
        };
    }

    private function mergeDefaults(string $key, mixed $value): array
    {
        $meta = $this->getConfigMeta($key);
        $defaults = $meta['defaults'] ?? [];

        return array_merge($defaults, $this->normalizeArray($value));
    }

    private function normalizeArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    private function getSiteDefaults(): array
    {
        return [
            'title' => '永宁一地通',
            'subtitle' => '永宁自己的生活圈',
            'description' => '永宁自己的生活圈',
            'logo' => '/logo.png',
            'icp' => trim((string) env('SITE_RECORD_NUMBER', '')),
        ];
    }

    private function getAnnouncementDefaults(): array
    {
        return [
            'enabled' => false,
            'title' => '站点公告',
            'content' => '',
        ];
    }

    private function normalizeAnnouncementSettings(array $config): array
    {
        $enabledValue = $config['enabled'] ?? false;
        if (is_string($enabledValue)) {
            $enabled = in_array(strtolower(trim($enabledValue)), ['1', 'true', 'on', 'yes'], true);
        } else {
            $enabled = (bool) $enabledValue;
        }

        return [
            'enabled' => $enabled,
            'title' => trim((string) ($config['title'] ?? '')),
            'content' => trim((string) ($config['content'] ?? '')),
        ];
    }

    private function getAliyunDirectMailDefaults(): array
    {
        return [
            'access_key_id' => '',
            'access_key_secret' => '',
            'account_name' => '',
            'from_alias' => '',
            'reply_to_address' => false,
            'ssl_verify' => true,
        ];
    }

    private function normalizeAliyunDirectMailSettings(array $config): array
    {
        return [
            'access_key_id' => trim((string) ($config['access_key_id'] ?? '')),
            'access_key_secret' => trim((string) ($config['access_key_secret'] ?? '')),
            'account_name' => trim((string) ($config['account_name'] ?? '')),
            'from_alias' => trim((string) ($config['from_alias'] ?? '')),
            'reply_to_address' => array_key_exists('reply_to_address', $config)
                ? (bool) $config['reply_to_address']
                : false,
            'ssl_verify' => array_key_exists('ssl_verify', $config)
                ? (bool) $config['ssl_verify']
                : true,
        ];
    }

    private function resolveFileUrl(string $path): string
    {
        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        return FileService::getFileUrl($path);
    }
}
