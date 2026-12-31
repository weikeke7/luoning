<?php

namespace app\service;

use app\model\PlatformConfigModel;
use EasyWeChat\Kernel\Exceptions\Exception;
use EasyWeChat\MiniApp\Application;
use support\exception\BusinessException;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

class WeChatMnpService
{

    protected $app;

    protected $config;

    public function __construct()
    {
        // 从数据库获取微信小程序配置
        $config = $this->getWeChatConfig();

        $app = new Application($config);

        $request = request();
        $symfony_request = $request
            ? new SymfonyRequest($request->get(), $request->post(), [], $request->cookie(), [], [], $request->rawBody())
            : new SymfonyRequest();
        $symfony_request->headers = new HeaderBag($request ? $request->header() : []);

        $app->setRequestFromSymfonyRequest($symfony_request);//必须替换服务端请求

        $this->app = $app;
        $this->config = $config;
    }

    /**
     * 获取微信小程序配置
     */
    private function getWeChatConfig()
    {
        try {
            // 从数据库获取配置
            $configData = PlatformConfigModel::getConfig('wechat_mnp');

            // 验证必要的配置项
            $requiredFields = ['app_id', 'secret'];
            foreach ($requiredFields as $field) {
                if (empty($configData[$field])) {
                    throw new BusinessException("微信小程序配置缺少必要参数: {$field}");
                }
            }
            
            return $configData;
        } catch (\Exception $e) {
            throw new BusinessException('获取微信小程序配置失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取当前配置
     * @return array
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    public function getServer()
    {
        return $this->app->getServer();
    }

    /**
     * @notes 小程序-根据code获取微信信息
     * @param string $code
     */
    public function getMnpResByCode(string $code)
    {
        $utils = $this->app->getUtils();
        $response = $utils->codeToSession($code);

        if (!isset($response['openid']) || empty($response['openid'])) {
            throw new Exception('获取openID失败');
        }

        return $response;
    }

    /**
     * @notes 检查一段文本是否含有违法违规内容
     * @param $openid
     * @param $content
     */
    public function msgSecCheck($openid, $content)
    {
        $openid = trim((string) $openid);
        $content = trim((string) $content);

        if ($openid === '' || $content === '') {
            return true;
        }

        $checkResJson = $this->app->getClient()->postJson('wxa/msg_sec_check', [
            'openid' => $openid,
            'content' => $content,
            'scene' => 3,
            'version' => 2,
        ]);
        $checkRes = json_decode((string) $checkResJson);
        $label = $checkRes->result->label ?? null;

        if ($label !== 100) {
            throw new BusinessException('根据社区规定，你当前的内容存在不合规内容',400);
        }

        return true;
    }

    /**
     * @notes 异步校验图片/音频是否含有违法违规内容
     * @param $openid
     * @param $content
     */
    public function mediaCheckAsync($openid, $mediaUrl, $mediaType = 2, $scene = 3)
    {
        return $this->app->getClient()->postJson('wxa/media_check_async', [
            'openid' => $openid,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType, // 1:音频;2:图片
            'version' => 2,
            'scene' => $scene,
        ]);
    }

    /** 完整返回微信 v2 检测结果；异常交由审核服务分类，绝不默认为通过。 */
    public function checkTextResult(string $openid, string $content, int $scene = 3): array
    {
        if (trim($openid) === '') {
            throw new \RuntimeException('请先使用微信登录后再提交内容');
        }
        $response = $this->app->getClient()->postJson('wxa/msg_sec_check', [
            'openid' => $openid,
            'content' => $content,
            'scene' => $scene,
            'version' => 2,
        ]);
        $result = json_decode((string) $response, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($result)) {
            throw new \RuntimeException('微信内容安全检测返回格式错误');
        }
        return $result;
    }

    /**
     * 发送订阅消息
     */
    public function sendSubscribeMessage(string $templateId, $touser, $page, $data)
    {
        return $this->app->getClient()->postJson('cgi-bin/message/subscribe/send', [
            'template_id' => $templateId,
            'page' => $page,
            'touser' => $touser,
            'data' => $data,
            'miniprogram_state' => 'formal',
            'lang' => 'zh_CN'
        ]);
    }

    /**
     * @notes 获取小程序二维码
     * @param string $code
     */
    public function getQrCode(string $page, string $scene)
    {
        return $this->app->getClient()->postJson('wxa/getwxacodeunlimit', [
            'page' => $page,
            'scene' => $scene
        ]);
    }

    /**
     * 获取ShortLink
     */
    public function getShortLink(string $pageUrl)
    {
        return $this->app->getClient()->postJson('wxa/genwxashortlink', [
            'page_url' => $pageUrl
        ]);
    }

    /**
     * 获取scheme码
     */
    public function generateScheme(string $pagePath = '', $query = '')
    {
        return $this->app->getClient()->postJson('wxa/generatescheme', [
            'jump_wxa' => [
                'path' => $pagePath,
                'query' => $query,
//                'env_version' => 'trial'
            ]
        ]);
    }

    /**
     * 查询scheme码
     */
    public function queryscheme($scheme)
    {
        return $this->app->getClient()->postJson('wxa/queryscheme', [
            'scheme' => $scheme
        ]);
    }
}
