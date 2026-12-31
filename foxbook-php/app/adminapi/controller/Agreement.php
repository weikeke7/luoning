<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\adminapi\controller;

use app\model\AgreementModel;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use Webman\Http\Request;

class Agreement extends BaseAdminApi
{
    // 后台只维护用户协议和隐私政策，避免通过请求参数写入其他协议记录
    private const AGREEMENT_IDS = ['1', '2'];

    public function saveAgreement(Request $request)
    {
        $raw = $request->post();
        try {
            $params = v::input($raw, [
                'id' => v::notEmpty()->setName('协议ID'),
                'title' => v::stringType()->notEmpty()->length(1, 50)->setName('标题'),
                'content' => v::stringType()->notEmpty()->setName('内容'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            if (!in_array((string) $params['id'], self::AGREEMENT_IDS, true)) {
                return $this->fail('不支持的协议类型');
            }

            $agreement = AgreementModel::find($params['id']);
            $data = [
                'title' => $params['title'],
                'content' => $params['content'],
            ];
            if (!$agreement) {
                AgreementModel::create(array_merge(['id' => $params['id']], $data));
            } else {
                $agreement->update($data);
            }

            return $this->success('协议更新成功');
        } catch (\Exception $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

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
