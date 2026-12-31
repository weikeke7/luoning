<?php
namespace app\middleware;

use Webman\MiddlewareInterface;
use Webman\Http\Response;
use Webman\Http\Request;
use support\Log;

class InstallCheck implements MiddlewareInterface
{
    public function process(Request $request, callable $handler) : Response
    {
        $installLock = base_path() . '/install.lock';
        $isInstalled = file_exists($installLock);
        
        // 获取当前请求路径
        $path = $request->path();

        // 1. 静态资源始终允许访问
        if ($path === '/favicon.ico' || 
            str_starts_with($path, '/assets/') || 
            str_starts_with($path, '/uploads/')) {
             return $handler($request);
        }

        // 2. 未安装状态的处理
        if (!$isInstalled) {
            // 如果当前访问的是安装路径，直接放行
            if ($path === '/install' || str_starts_with($path, '/install/')) {
                return $handler($request);
            }
            // 否则强制跳转到安装页
            return redirect('/install/index');
        } 
        
        // 3. 已安装状态的处理
        // 特殊允许访问安装成功页（防止刚安装完跳转被拦截）
        if ($path === '/install/success') {
            return $handler($request);
        }

        // 如果已安装且当前访问的是其他安装路径，则跳转到首页
        if ($path === '/install' || str_starts_with($path, '/install/')) {
            return redirect('/');
        }

        // 放行其他正常请求
        return $handler($request);
    }
}
