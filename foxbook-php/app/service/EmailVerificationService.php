<?php

namespace app\service;

use RuntimeException;
use support\Request;
use support\Redis;

class EmailVerificationService
{
    public const SCENE_LOGIN = 'login';
    public const SCENE_REGISTER = 'register';

    private const EXPIRE_MINUTES = 10;
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const MAX_VERIFY_ATTEMPTS = 5;

    public function __construct(
        private readonly AliyunDirectMailService $mailService = new AliyunDirectMailService(),
    ) {
    }

    public function send(string $email, string $scene, ?Request $request = null): void
    {
        $this->assertSupportedScene($scene);

        $cooldownKey = $this->cooldownKey($email, $scene);
        if (Redis::get($cooldownKey)) {
            throw new RuntimeException('Please wait a minute before requesting another code.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $payload = [
            'email' => $email,
            'scene' => $scene,
            'code' => $code,
            'expires_at' => time() + self::EXPIRE_MINUTES * 60,
            'attempts' => 0,
            'ip' => $request?->getRealIp(),
        ];

        Redis::setEx($this->codeKey($email, $scene), self::EXPIRE_MINUTES * 60, json_encode($payload, JSON_UNESCAPED_UNICODE));
        Redis::setEx($cooldownKey, self::RESEND_COOLDOWN_SECONDS, '1');

        try {
            $this->mailService->sendVerificationCode($email, $code, $scene);
        } catch (\Throwable $exception) {
            Redis::del($this->codeKey($email, $scene));
            Redis::del($cooldownKey);
            throw $exception;
        }
    }

    public function verify(string $email, string $scene, string $code, bool $consume = true): bool
    {
        $this->assertSupportedScene($scene);

        $key = $this->codeKey($email, $scene);
        $raw = Redis::get($key);
        if (!$raw) {
            return false;
        }

        $record = json_decode((string) $raw, true);
        if (!is_array($record)) {
            Redis::del($key);
            return false;
        }

        if (($record['expires_at'] ?? 0) < time()) {
            Redis::del($key);
            return false;
        }

        if ((int) ($record['attempts'] ?? 0) >= self::MAX_VERIFY_ATTEMPTS) {
            Redis::del($key);
            return false;
        }

        if (!hash_equals((string) ($record['code'] ?? ''), $code)) {
            $record['attempts'] = (int) ($record['attempts'] ?? 0) + 1;
            $ttl = Redis::ttl($key);
            if ($ttl > 0) {
                Redis::setEx($key, $ttl, json_encode($record, JSON_UNESCAPED_UNICODE));
            } else {
                Redis::del($key);
            }
            return false;
        }

        if ($consume) {
            Redis::del($key);
        }

        return true;
    }

    private function codeKey(string $email, string $scene): string
    {
        return 'email_verification:' . $scene . ':' . md5(strtolower($email));
    }

    private function cooldownKey(string $email, string $scene): string
    {
        return 'email_verification_cooldown:' . $scene . ':' . md5(strtolower($email));
    }

    private function assertSupportedScene(string $scene): void
    {
        if (!in_array($scene, [self::SCENE_LOGIN, self::SCENE_REGISTER], true)) {
            throw new RuntimeException('Unsupported verification scene.');
        }
    }
}
