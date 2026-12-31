<?php

namespace app\api\controller;

use app\model\MediaCheckTaskModel;
use app\service\ContentModerationService;
use app\service\WeChatMnpService;
use support\Db;

class WechatMp extends BaseApi
{
    public function wxService()
    {
        // EasyWeChat 校验消息签名后，才将回调交给审核状态机。
        $server = (new WeChatMnpService())->getServer();
        $server->addEventListener('wxa_media_check', function ($message, \Closure $next) {
            $payload = is_array($message) ? $message : json_decode(json_encode($message), true);
            if (!is_array($payload)) {
                return;
            }
            if ((new ContentModerationService())->callback($payload)) {
                return;
            }
            // 旧任务只记录检测结论，不再删图或改变新版业务状态。
            // 原始内容必须保留，供对应内容管理页面人工复核。
            $trace = trim((string) ($payload['trace_id'] ?? ''));
            if ($trace === '') {
                return;
            }
            $suggest = (int) ($payload['errcode'] ?? -1) === 0
                ? (string) ($payload['result']['suggest'] ?? 'review') : 'error';
            MediaCheckTaskModel::where('trace_id', $trace)->update(['status' => $suggest]);
            Db::table('media_check')->where('trace_id', $trace)->update(['is_risky' => $suggest]);
        });
        $response = $server->serve();
        return response($response->getBody()->getContents(), $response->getStatusCode(), $response->getHeaders());
    }
}
