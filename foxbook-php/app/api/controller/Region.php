<?php

namespace app\api\controller;

use app\service\RegionService;
use support\Request;
use support\Response;

class Region extends BaseApi
{
    /**
     * 地区级联按父级懒加载，避免一次返回六十多万条村级数据。
     */
    public function getChildren(Request $request): Response
    {
        $parentCode = trim((string) $request->get('parent_code', RegionService::ROOT_PARENT_CODE));
        $service = new RegionService();

        if (!$service->isValidCode($parentCode)) {
            return $this->fail('父级地区编码格式不正确');
        }

        return $this->success($service->getChildren($parentCode));
    }
}
