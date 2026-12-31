<?php

namespace app\service;

use app\model\UsersModel;
use Ramsey\Uuid\Uuid;
use support\exception\BusinessException;
use support\Redis;

class UserAccountService
{
    public const DEFAULT_API_TOKEN_TTL = 7 * 24 * 3600;

    /**
     * 统一生成用户基础资料，避免注册、后台建号、小程序首登各写一份。
     */
    public function buildCreatePayload(array $attributes = [], ?int $terminal = null): array
    {
        $payload = array_merge([
            'sn' => UsersModel::generateUniqueSn(),
            'status' => UsersModel::STATUS_NORMAL,
        ], $attributes);

        if ($terminal !== null) {
            $payload['terminal'] = $terminal;
        }

        return array_filter($payload, static fn ($value) => $value !== null);
    }

    public function ensureCanLogin(?UsersModel $user, string $notFoundMessage = '用户不存在'): UsersModel
    {
        if (!$user) {
            throw new BusinessException($notFoundMessage, 400);
        }

        if (UsersModel::isDisabledStatus((int) $user->status)) {
            throw new BusinessException('该账号已被禁用，请联系管理员处理', 400);
        }

        return $user;
    }

    public function issueApiToken(string $userId, int $ttl = self::DEFAULT_API_TOKEN_TTL): string
    {
        $token = Uuid::uuid7()->toString();
        Redis::setEx($token, $ttl, $userId);

        return $token;
    }

    /**
     * 登录成功后统一刷新登录元信息，减少多端重复逻辑。
     */
    public function refreshLoginInfo(UsersModel $user, string $ip, ?int $terminal = null): UsersModel
    {
        $payload = [
            'last_login_time' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip,
        ];

        if ($terminal !== null) {
            $payload['terminal'] = $terminal;
        }

        $user->update($payload);

        return $user->fresh();
    }
}
