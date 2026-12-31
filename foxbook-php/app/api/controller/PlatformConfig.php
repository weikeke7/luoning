<?php

namespace app\api\controller;

use app\service\PlatformConfigService;

class PlatformConfig extends BaseApi
{
    public function getPublicSiteConfig()
    {
        return $this->success(
            (new PlatformConfigService())->getPublicSiteSettings()
        );
    }
}
