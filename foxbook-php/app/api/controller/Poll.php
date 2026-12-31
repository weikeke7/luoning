<?php

namespace app\api\controller;

use app\model\UsersModel;
use app\service\PollService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use RuntimeException;
use support\Request;

class Poll extends BaseApi
{
    public function vote(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'poll_id' => v::stringType()->notEmpty()->setName('投票ID'),
                'option_ids' => v::arrayType()->notEmpty()->setName('投票选项'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $userId = $this->getUserId();
            UsersModel::checkUser($userId);

            return $this->success(
                (new PollService())->submitVote($params['poll_id'], $userId, $params['option_ids']),
                '投票成功'
            );
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }
}
