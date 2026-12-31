<?php

namespace app\service;

use GuzzleHttp\Client;
use RuntimeException;
use support\Log;

class AliyunDirectMailService
{
    private const ENDPOINT = 'https://dm.aliyuncs.com/';
    private const VERSION = '2015-11-23';

    public function sendVerificationCode(string $toAddress, string $code, string $scene): void
    {
        $configService = new PlatformConfigService();
        $mailConfig = $configService->getAliyunDirectMailSettings();
        $siteConfig = $configService->getSiteSettings();

        $accessKeyId = $mailConfig['access_key_id'];
        $accessKeySecret = $mailConfig['access_key_secret'];
        $accountName = $mailConfig['account_name'];

        if ($accessKeyId === '' || $accessKeySecret === '' || $accountName === '') {
            throw new RuntimeException('Aliyun DirectMail is not configured in platform settings.');
        }

        $siteName = $mailConfig['from_alias'] ?: $siteConfig['title'];
        $subject = $scene === EmailVerificationService::SCENE_LOGIN
            ? sprintf('【%s】登录验证码', $siteName)
            : sprintf('【%s】注册验证码', $siteName);

        $params = [
            'AccessKeyId' => $accessKeyId,
            'Action' => 'SingleSendMail',
            'AccountName' => $accountName,
            'AddressType' => '1',
            'Format' => 'JSON',
            'FromAlias' => $siteName,
            'ReplyToAddress' => $mailConfig['reply_to_address'] ? 'true' : 'false',
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureNonce' => bin2hex(random_bytes(16)),
            'SignatureVersion' => '1.0',
            'Subject' => $subject,
            'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'ToAddress' => $toAddress,
            'HtmlBody' => $this->buildHtmlBody($siteName, $code, $scene),
            'Version' => self::VERSION,
        ];

        $params['Signature'] = $this->sign($params, $accessKeySecret);

        $client = new Client([
            'timeout' => 10,
            'verify' => $mailConfig['ssl_verify'],
        ]);

        $response = $client->post(self::ENDPOINT, [
            'form_params' => $params,
        ]);

        $payload = json_decode((string) $response->getBody(), true);
        if (!is_array($payload)) {
            throw new RuntimeException('Aliyun DirectMail returned an invalid response.');
        }

        if (!empty($payload['Code']) && $payload['Code'] !== 'OK') {
            Log::warning('Aliyun DirectMail send failed', $payload);
            throw new RuntimeException((string) ($payload['Message'] ?? 'Failed to send email.'));
        }
    }

    private function buildHtmlBody(string $siteName, string $code, string $scene): string
    {
        $sceneLabel = $scene === EmailVerificationService::SCENE_LOGIN ? '登录' : '注册';

        return sprintf(
            '<div style="font-family:Arial,PingFang SC,Microsoft YaHei,sans-serif;line-height:1.7;color:#1f2937;">'
            . '<h2 style="margin:0 0 12px;">%s 邮箱验证码</h2>'
            . '<p style="margin:0 0 12px;">您正在进行 %s 操作。</p>'
            . '<p style="margin:0 0 12px;">本次验证码为：</p>'
            . '<div style="display:inline-block;padding:10px 18px;border-radius:10px;background:#eff6ff;color:#1d4ed8;font-size:24px;font-weight:700;letter-spacing:6px;">%s</div>'
            . '<p style="margin:12px 0 0;">验证码 10 分钟内有效，请勿泄露给他人。</p>'
            . '<p style="margin:12px 0 0;color:#6b7280;font-size:13px;">如果这不是您的操作，请忽略本邮件。</p>'
            . '</div>',
            htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($sceneLabel, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($code, ENT_QUOTES, 'UTF-8'),
        );
    }

    private function sign(array $params, string $accessKeySecret): string
    {
        ksort($params);
        $canonicalized = [];
        foreach ($params as $key => $value) {
            $canonicalized[] = $this->percentEncode((string) $key) . '=' . $this->percentEncode((string) $value);
        }

        $stringToSign = 'POST&%2F&' . $this->percentEncode(implode('&', $canonicalized));

        return base64_encode(hash_hmac('sha1', $stringToSign, $accessKeySecret . '&', true));
    }

    private function percentEncode(string $value): string
    {
        return str_replace(
            ['+', '*', '%7E'],
            ['%20', '%2A', '~'],
            rawurlencode($value)
        );
    }
}
