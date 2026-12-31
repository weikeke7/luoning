<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\api\controller;

use app\model\AgreementModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class Agreement extends BaseApi
{
    public function getAgreement(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'id' => v::notEmpty()->setName('协议ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $agreement = AgreementModel::find($params['id']);

            return $this->success($agreement);
        } catch (\Exception $e) {
            return $this->fail('获取失败：' . $e->getMessage());
        }
    }

}