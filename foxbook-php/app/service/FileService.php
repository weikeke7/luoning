<?php

namespace app\service;

use app\model\PlatformConfigModel;
use support\exception\BusinessException;

class FileService
{
    /**
     * 获取文件完整URL
     * @param string $filePath 文件路径
     * @return string
     */
    public static function getFileUrl(string $filePath): string
    {
        try {
            if (str_starts_with($filePath, 'http://') || str_starts_with($filePath, 'https://')) {
                return $filePath;
            }

            // 获取阿里云OSS配置
            $ossConfig = PlatformConfigModel::getConfig('aliyun_oss');
            
            if (!$ossConfig) {
                throw new BusinessException('阿里云OSS配置不存在',400);
            }
            
            // 验证必要的配置项
            if (!isset($ossConfig['bucket']) || !isset($ossConfig['regionId'])) {
                throw new BusinessException('阿里云OSS配置缺少必要参数',400);
            }
            
            // 构建OSS域名：bucket + oss-regionId + .aliyuncs.com
            $domain = $ossConfig['bucket'] . '.oss-' . $ossConfig['regionId'] . '.aliyuncs.com';
            
            // 确保文件路径以/开头
            if (!str_starts_with($filePath, '/')) {
                $filePath = '/' . $filePath;
            }
            
            // 返回完整的HTTPS URL
            return 'https://' . $domain . $filePath;
            
        } catch (\Exception $e) {
            // 返回原始路径作为降级处理
            return $filePath;
        }
    }
}
