<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\middleware;

use app\service\AdminPermissionService;
use app\service\RequestAuthService;
use ReflectionClass;
use Webman\MiddlewareInterface;
use Webman\Http\Response;
use Webman\Http\Request;
class AuthCheck implements MiddlewareInterface
{
    //不验证权限白名单
    protected array $whitelist = [
        '/adminapi/auth/getInfo',
        '/adminapi/auth/getMenus'
    ];
    public function process(Request $request, callable $handler) : Response
    {
        // 通过反射获取控制器哪些方法不需要登录
        $controller = new ReflectionClass($request->controller);
        $noNeedLogin = $controller->getDefaultProperties()['noNeedLogin'] ?? [];

        // 访问的方法需要登录
        if (!in_array($request->action, $noNeedLogin)) {
            // 获取请求头中的token
            $token = trim((string) $request->header('authorization', ''));
            if ($token === '') {
                return json(["code" => 2001, "message" => "缺少请求头参数：authorization"]);
            }

            $permissionService = $this->permissionService();
            $adminId = $this->authContext()->resolveAdminId($request);
            if (empty($adminId)) {
                return json(["code" => 2001, "message" => "登录已过期"]);
            } else {
                $hasPermission = $permissionService->hasPathPermission(
                    (string) $adminId,
                    $request->path(),
                    $this->whitelist
                );
                if (!$hasPermission) {
                    return json(["code" => 403, "message" => "暂无访问权限"]);
                }else{
                    $request->admin_id = $adminId;
                }
            }

        }

        // 不需要登录，请求继续向洋葱芯穿越
        return $handler($request);
    }

    private function permissionService(): AdminPermissionService
    {
        return new AdminPermissionService();
    }

    private function authContext(): RequestAuthService
    {
        return new RequestAuthService();
    }
}
