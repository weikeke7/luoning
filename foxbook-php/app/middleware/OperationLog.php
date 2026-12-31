<?php

namespace app\middleware;

use app\model\OperationLogModel;
use app\service\RequestAuthService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class OperationLog implements MiddlewareInterface
{
    public function process(Request $request, callable $handler): Response
    {
        $startTime = microtime(true);
        $response = $handler($request);
        $duration = round((microtime(true) - $startTime) * 1000, 2);

        $this->logOperation($request, $response, $duration);

        return $response;
    }

    private function logOperation(Request $request, Response $response, float $duration): void
    {
        try {
            $actor = $this->resolveActor($request);
            $payload = OperationLogModel::filterFillableColumns([
                'user_id' => $actor['user_id'],
                'admin_id' => $actor['admin_id'],
                'user_type' => $actor['user_type'],
                'method' => strtoupper($request->method()),
                'url' => $request->uri(),
                'request_data' => $this->filterSensitiveData($request->all()),
                'response_code' => $response->getStatusCode(),
                'is_success' => $this->isSuccessResponse($response) ? 1 : 0,
                'duration' => $duration,
                'ip' => $request->getRealIp(),
                'user_agent' => $request->header('user-agent', ''),
            ]);

            if (!empty($payload['url'])) {
                OperationLogModel::create($payload);
            }
        } catch (\Throwable $exception) {
            error_log('操作日志记录失败: ' . $exception->getMessage());
        }
    }

    private function resolveActor(Request $request): array
    {
        return $this->authContext()->resolveActor($request);
    }

    private function isSuccessResponse(Response $response): bool
    {
        if ($response->getStatusCode() !== 200) {
            return false;
        }

        $body = $response->rawBody();
        if (!is_string($body) || $body === '') {
            return true;
        }

        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            return true;
        }

        return !isset($payload['code']) || (int) $payload['code'] === 200;
    }

    private function filterSensitiveData(array $data): array
    {
        // contact 是二手闲置发布时填写的个人联系方式，属于敏感信息，禁止落操作日志
        $sensitiveFields = ['password', 'authorization', 'token', 'contact', 'phone'];

        foreach ($sensitiveFields as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = '***';
            }
        }

        return $data;
    }

    private function authContext(): RequestAuthService
    {
        return new RequestAuthService();
    }
}
