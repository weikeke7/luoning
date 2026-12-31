<?php

namespace app\adminapi\controller;

use app\service\PollService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use RuntimeException;
use support\Request;

class Poll extends BaseAdminApi
{
    public function close(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'poll_id' => v::stringType()->notEmpty()->setName('投票ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            return $this->success((new PollService())->close($params['poll_id']), '投票已关闭');
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }
}
