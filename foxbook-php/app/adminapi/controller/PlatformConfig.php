<?php

namespace app\adminapi\controller;

use app\model\PlatformConfigModel;
use app\service\PlatformConfigService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class PlatformConfig extends BaseAdminApi
{
    protected $dataModel = PlatformConfigModel::class;
    protected array $allowSearch = ['name', 'key'];

    public function getPlatformConfig(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'key' => v::optional(v::stringType()->notEmpty())->setName('配置键'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $configKey = $params['key'] ?? null;

        if (!empty($configKey)) {
            $config = (new PlatformConfigService())->getConfigPayload($configKey);
            if (!$config) {
                return $this->fail('配置不存在');
            }

            return $this->success($config);
        }

        return $this->success(PlatformConfigModel::getAllConfigs());
    }

    public function saveConfig(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'name' => v::stringType()->notEmpty()->setName('配置名称'),
                'key' => v::stringType()->notEmpty()->setName('配置键'),
                'value' => v::arrayType()->setName('配置值'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $config = (new PlatformConfigService())->saveConfig(
                $params['key'],
                $params['name'],
                $params['value']
            );

            return $this->success($config, '配置更新成功');
        } catch (\Throwable $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }
}
