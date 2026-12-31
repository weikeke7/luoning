<?php
/**
 * This file is part of webman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author    walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link      http://www.workerman.net/
 * @license   http://www.opensource.org/licenses/mit-license.php MIT License
 */

namespace app;

use Throwable;
use Webman\Exception\BusinessException as WebmanBusinessException;
use Webman\Exception\ExceptionHandler;
use Webman\Http\Request;
use Webman\Http\Response;
use function htmlspecialchars;
use function in_array;
use function json;
use function str_starts_with;

class AppExceptionHandler extends ExceptionHandler
{
    public $dontReport = [
        WebmanBusinessException::class,
    ];

    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    public function render(Request $request, Throwable $exception): Response
    {
        if ($this->debug && !($exception instanceof WebmanBusinessException)) {
            return parent::render($request, $exception);
        }

        $renderJson = $this->shouldRenderJson($request);
        $statusCode = $this->resolveStatusCode($exception, $renderJson);

        if ($renderJson) {
            $message = $exception instanceof WebmanBusinessException
                ? $exception->getMessage()
                : ($this->debug ? $exception->getMessage() : $this->defaultMessage($statusCode));

            $payload = [
                'code' => $exception->getCode() ?: $statusCode,
                'message' => $message,
            ];

            if ($this->debug && !($exception instanceof WebmanBusinessException)) {
                $payload['trace'] = (string) $exception;
            }

            return json($payload)->withStatus($statusCode);
        }

        $message = $exception instanceof WebmanBusinessException
            ? $exception->getMessage()
            : $this->defaultMessage($statusCode);

        return new Response(
            $statusCode,
            ['Content-Type' => 'text/html; charset=utf-8'],
            $this->renderHtmlErrorPage($statusCode, $message)
        );
    }

    private function shouldRenderJson(Request $request): bool
    {
        $path = trim($request->path(), '/');

        if (
            $path === 'api' ||
            str_starts_with($path, 'api/') ||
            $path === 'adminapi' ||
            str_starts_with($path, 'adminapi/') ||
            $path === 'common/AlibabaCloud/credential' ||
            $path === 'AlibabaCloud/credential'
        ) {
            return true;
        }

        return $request->expectsJson();
    }

    private function resolveStatusCode(Throwable $exception, bool $renderJson): int
    {
        $code = (int) $exception->getCode();

        if ($exception instanceof WebmanBusinessException) {
            // JSON API 通过响应体 code 表达业务结果，HTTP 状态仅用于标识系统层异常。
            if ($renderJson) {
                return 200;
            }

            if ($code === 2001) {
                return 401;
            }

            if ($code === 400) {
                return 422;
            }

            if (in_array($code, [401, 403, 404, 422], true)) {
                return $code;
            }
        }

        if ($code >= 400 && $code < 600) {
            return $code;
        }

        return 500;
    }

    private function defaultMessage(int $statusCode): string
    {
        return match ($statusCode) {
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            422 => 'Unprocessable Entity',
            default => 'Server internal error',
        };
    }

    private function renderHtmlErrorPage(int $statusCode, string $message): string
    {
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$statusCode}</title>
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f7f7f8; color: #111827; }
        .wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { width: min(560px, 100%); background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 16px 40px rgba(15, 23, 42, 0.08); }
        h1 { margin: 0 0 12px; font-size: 40px; }
        p { margin: 0; line-height: 1.7; color: #4b5563; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <h1>{$statusCode}</h1>
            <p>{$safeMessage}</p>
        </div>
    </div>
</body>
</html>
HTML;
    }
}
