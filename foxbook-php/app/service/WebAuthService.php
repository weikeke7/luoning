<?php

namespace app\service;

use Ramsey\Uuid\Uuid;
use support\Redis;
use support\Request;

class WebAuthService
{
    private const COOKIE_NAME = 'web_auth';
    private const COOKIE_TTL = 7 * 24 * 3600;
    private const REDIS_PREFIX = 'web_auth:';

    public function resolveUserIdFromRequest(?Request $request = null): ?string
    {
        $request ??= request();
        $token = $this->resolveTokenFromRequest($request);
        if ($token === null) {
            return null;
        }

        $userId = Redis::get($this->redisKey($token));

        return $userId ? (string) $userId : null;
    }

    public function issueAuthCookie($response, string $userId)
    {
        $request = request();
        $this->revokeCurrentToken($request);

        $token = Uuid::uuid7()->toString();
        Redis::setEx($this->redisKey($token), self::COOKIE_TTL, $userId);

        return $response->cookie(
            self::COOKIE_NAME,
            $token,
            self::COOKIE_TTL,
            '/',
            '',
            false,
            true,
            'Lax'
        );
    }

    public function clearAuthCookie($response)
    {
        $this->revokeCurrentToken(request());

        return $response->cookie(self::COOKIE_NAME, '', 0, '/', '', false, true, 'Lax');
    }

    public function revokeCurrentToken(?Request $request = null): void
    {
        $request ??= request();
        $token = $this->resolveTokenFromRequest($request);
        if ($token === null) {
            return;
        }

        Redis::del($this->redisKey($token));
    }

    private function resolveTokenFromRequest(?Request $request = null): ?string
    {
        $request ??= request();
        $token = trim((string) $request->cookie(self::COOKIE_NAME, ''));

        return $token === '' ? null : $token;
    }

    private function redisKey(string $token): string
    {
        return self::REDIS_PREFIX . $token;
    }
}
