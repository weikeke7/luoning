<?php

namespace app\adminapi\controller;

use app\service\PlatformConfigService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class AnnouncementConfig extends BaseAdminApi
{
    public function getConfig()
    {
        $config = (new PlatformConfigService())->getConfigPayload(PlatformConfigService::ANNOUNCEMENT_KEY);
        if (!$config) {
            return $this->fail('公告配置不存在');
        }

        return $this->success($config);
    }

    public function saveConfig(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'value' => v::arrayType()->setName('公告配置'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            // 公告走独立入口，只允许修改 announcement 配置，避免开放通用平台配置的读写权限
            $config = (new PlatformConfigService())->saveConfig(
                PlatformConfigService::ANNOUNCEMENT_KEY,
                '公告配置',
                $params['value']
            );

            return $this->success($config, '公告配置保存成功');
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }
}
