<?php

namespace app\common\controller;

use app\BaseController;
use app\model\PlatformConfigModel;
use support\exception\BusinessException;
use support\Log;
use Throwable;

class AlibabaCloud extends BaseController
{
    /**
     * 管理后台共用上传入口仍走 common 控制器，这里显式绑定一条接口权限，
     * 避免只要拿到后台 token 就能越过菜单权限直接申请上传凭证。
     */
    private const ADMIN_UPLOAD_PERMISSION_PATH = '/common/AlibabaCloud/credential';
    private const MAX_UPLOAD_SIZE_BYTES = 10 * 1024 * 1024;

    protected function resolveUploadActor(): ?array
    {
        return $this->authContext()->resolveUploadActor(request(), self::ADMIN_UPLOAD_PERMISSION_PATH);
    }

    protected function resolveOssConfig(): array
    {
        $config = PlatformConfigModel::getConfig('aliyun_oss');
        $config = is_array($config) ? $config : [];

        // regionId 兼容 cn-beijing、oss-cn-beijing.aliyuncs.com 等常见填写方式
        $regionId = trim((string) ($config['regionId'] ?? env('ALIYUN_OSS_REGION_ID', '')));
        $regionId = (string) preg_replace('/^oss-/', '', $regionId);
        $regionId = (string) preg_replace('/\.aliyuncs\.com$/i', '', $regionId);

        return [
            'regionId' => $regionId,
            'bucket' => trim((string) ($config['bucket'] ?? env('ALIYUN_OSS_BUCKET', ''))),
            'accessKeyId' => trim((string) ($config['accessKeyId'] ?? env('ALIYUN_OSS_ACCESS_KEY_ID', ''))),
            'accessKeySecret' => trim((string) ($config['accessKeySecret'] ?? env('ALIYUN_OSS_ACCESS_KEY_SECRET', ''))),
        ];
    }

    public function credential()
    {
        try {
            $actor = $this->resolveUploadActor();
            if (!$actor) {
                return $this->fail('请先登录后再上传文件', 401);
            }

            $config = $this->resolveOssConfig();
            $requiredFields = [
                'regionId' => 'OSS Region',
                'bucket' => 'OSS Bucket',
                'accessKeyId' => 'OSS AccessKeyId',
                'accessKeySecret' => 'OSS AccessKeySecret',
            ];

            foreach ($requiredFields as $field => $label) {
                if ($config[$field] === '') {
                    return $this->fail("OSS 上传配置不完整，缺少：{$label}");
                }
            }

            $region = $config['regionId'];
            $bucket = $config['bucket'];
            $host = "https://{$bucket}.oss-{$region}.aliyuncs.com";
            $dir = 'uploads/' . $actor['type'] . '/' . $actor['id'] . '/';

            // 使用 OSS PostObject 服务端直签：AccessKey Secret 只留在服务端，
            // 前端拿到的是受 key 前缀、文件大小和过期时间约束的表单策略。
            $expiresAt = time() + 3600;
            $expiration = gmdate('Y-m-d\TH:i:s\Z', $expiresAt);
            $policyMap = [
                'expiration' => $expiration,
                'conditions' => [
                    ['bucket' => $bucket],
                    ['starts-with', '$key', $dir],
                    ['content-length-range', 1, self::MAX_UPLOAD_SIZE_BYTES],
                ],
            ];

            $policyJson = json_encode($policyMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($policyJson === false) {
                throw new \RuntimeException('OSS 上传策略生成失败');
            }
            $policy = base64_encode($policyJson);
            $signature = base64_encode(hash_hmac('sha1', $policy, $config['accessKeySecret'], true));

            return $this->success([
                'access_key_id' => $config['accessKeyId'],
                'policy' => $policy,
                'signature' => $signature,
                'host' => $host,
                'dir' => $dir,
                'expire' => $expiresAt,
            ]);
        } catch (BusinessException $e) {
            return $this->fail($e->getMessage(), (int) ($e->getCode() ?: 400));
        } catch (Throwable $e) {
            // 第三方 SDK 异常可能包含带签名的完整请求地址，禁止原样返回或写入日志。
            Log::error('获取阿里云 OSS 临时凭证失败', [
                'exception_class' => $e::class,
                'exception_code' => (int) $e->getCode(),
                'exception_file' => $e->getFile(),
                'exception_line' => $e->getLine(),
            ]);

            return $this->fail('获取上传凭证失败，请稍后重试');
        }
    }

}
