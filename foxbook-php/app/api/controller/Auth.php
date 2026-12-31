<?php

namespace app\api\controller;

use app\model\UsersModel;
use app\service\EmailVerificationService;
use app\service\UserAccountService;
use app\service\WeChatMnpService;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use RuntimeException;
use support\Log;
use support\Request;
use support\Response;

class Auth extends BaseApi
{
    public function accountLogin(Request $request): Response
    {
        try {
            $params = v::input($request->post(), [
                'username' => v::notEmpty()->setName('用户名'),
                'password' => v::notEmpty()->setName('密码'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $user = UsersModel::where('username', $params['username'])
            ->orWhere('email', $params['username'])
            ->first();

        if (!$user || !password_verify($params['password'], (string) $user->password)) {
            return $this->fail('用户名或密码错误');
        }

        try {
            $user = $this->accountService()->ensureCanLogin($user, '用户不存在');
            $user = $this->accountService()->refreshLoginInfo($user, $request->getRealIp(), 2);
            $token = $this->accountService()->issueApiToken((string) $user->id);
        } catch (\Throwable $exception) {
            return $this->fail($exception->getMessage(), 400);
        }

        return $this->success([
            'token' => $token,
            'user' => $user,
        ], '登录成功');
    }

    public function sendEmailCode(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'email' => v::email()->setName('邮箱'),
                'scene' => v::optional(v::stringType()->notEmpty())->setName('场景'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $email = (string) $params['email'];
        $scene = (string) ($params['scene'] ?? EmailVerificationService::SCENE_REGISTER);

        if (!in_array($scene, [EmailVerificationService::SCENE_LOGIN, EmailVerificationService::SCENE_REGISTER], true)) {
            return $this->fail('验证码场景不正确');
        }

        if ($scene === EmailVerificationService::SCENE_LOGIN && !UsersModel::where('email', $email)->exists()) {
            return $this->fail('该邮箱尚未注册账号');
        }

        if ($scene === EmailVerificationService::SCENE_REGISTER && UsersModel::where('email', $email)->exists()) {
            return $this->fail('该邮箱已被注册');
        }

        try {
            $this->verificationService()->send($email, $scene, $request);
        } catch (RuntimeException $exception) {
            return $this->fail($exception->getMessage());
        } catch (\Throwable $exception) {
            Log::error('Failed to send API email verification code: ' . $exception->getMessage(), [
                'email' => $email,
                'scene' => $scene,
            ]);

            return $this->fail('验证码发送失败，请稍后重试');
        }

        return $this->success(null, '验证码已发送');
    }

    public function accountRegister(Request $request): Response
    {
        try {
            $params = v::input($request->post(), [
                'username' => v::notEmpty()->setName('用户名'),
                'email' => v::email()->setName('邮箱'),
                'password' => v::notEmpty()->length(6, null)->setName('密码'),
                'code' => v::notEmpty()->length(6, 6)->setName('验证码'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        if (UsersModel::where('username', $params['username'])->exists()) {
            return $this->fail('用户名已存在');
        }

        if (UsersModel::where('email', $params['email'])->exists()) {
            return $this->fail('邮箱已被注册');
        }

        if (!$this->verificationService()->verify($params['email'], EmailVerificationService::SCENE_REGISTER, $params['code'])) {
            return $this->fail('验证码错误或已过期');
        }

        UsersModel::create($this->accountService()->buildCreatePayload([
            'username' => $params['username'],
            'nickname' => '用户' . time(),
            'email' => $params['email'],
            'password' => password_hash($params['password'], PASSWORD_DEFAULT),
        ], 2));

        return $this->success(null, '注册成功');
    }

    public function mnpLogin(Request $request): Response
    {
        try {
            $params = v::input($request->post(), [
                'code' => v::notEmpty()->setName('微信 code'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $weChatService = new WeChatMnpService();
            $wechatData = $weChatService->getMnpResByCode($params['code']);

            if (!$wechatData) {
                return $this->fail('微信授权失败，请重试');
            }

            $userData = [
                'nickname' => '用户' . time(),
            ];

            if (isset($wechatData['unionid'])) {
                $userData['unionid'] = $wechatData['unionid'];
            }

            $user = UsersModel::firstOrCreate(
                ['openid' => $wechatData['openid']],
                $this->accountService()->buildCreatePayload($userData, 1)
            );

            $user = $this->accountService()->ensureCanLogin($user, '用户不存在');
            $user = $this->accountService()->refreshLoginInfo($user, $request->getRealIp(), 1);
            $token = $this->accountService()->issueApiToken((string) $user->id);

            return $this->success([
                'token' => $token,
                'user' => $user,
            ]);
        } catch (\Throwable $e) {
            return $this->fail('登录失败: ' . $e->getMessage());
        }
    }

    private function verificationService(): EmailVerificationService
    {
        return new EmailVerificationService();
    }

    private function accountService(): UserAccountService
    {
        return new UserAccountService();
    }
}
