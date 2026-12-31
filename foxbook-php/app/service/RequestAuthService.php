<?php

namespace app\service;

use app\model\UsersModel;
use support\exception\BusinessException;
use support\Redis;
use support\Request;

class RequestAuthService
{
    public function __construct(
        private readonly WebAuthService $webAuthService = new WebAuthService(),
        private readonly AdminPermissionService $adminPermissionService = new AdminPermissionService(),
    ) {
    }

    public function requireApiUserId(?Request $request = null): string
    {
        $request ??= request();

        if ($this->resolveAuthorizationToken($request) === null) {
            throw new BusinessException('缺少请求参数：Authorization', 2001);
        }

        $userId = $this->resolveApiUserId($request);
        if ($userId === null) {
            throw new BusinessException('token无效或已过期', 2001);
        }

        return $userId;
    }

    public function resolveApiUserId(?Request $request = null): ?string
    {
        $request ??= request();
        $token = $this->resolveAuthorizationToken($request);

        if ($token === null) {
            return null;
        }

        $userId = Redis::get($token);
        if (!$userId) {
            return null;
        }

        return UsersModel::where('id', $userId)->exists() ? (string) $userId : null;
    }

    public function resolveWebUserId(?Request $request = null): ?string
    {
        $request ??= request();

        return $this->webAuthService->resolveUserIdFromRequest($request);
    }

    public function resolveWebUser(?Request $request = null): ?UsersModel
    {
        $request ??= request();
        $userId = $this->resolveWebUserId($request);

        if ($userId === null) {
            return null;
        }

        $user = UsersModel::find($userId);
        if (!$user || UsersModel::isDisabledStatus((int) $user->status)) {
            $this->webAuthService->revokeCurrentToken($request);

            return null;
        }

        return $user;
    }

    public function issueWebAuthCookie($response, string $userId)
    {
        return $this->webAuthService->issueAuthCookie($response, $userId);
    }

    public function clearWebAuthCookie($response)
    {
        return $this->webAuthService->clearAuthCookie($response);
    }

    public function resolveAdminId(?Request $request = null): ?string
    {
        $request ??= request();
        $token = $this->resolveAuthorizationToken($request);

        if ($token === null) {
            return null;
        }

        return $this->adminPermissionService->resolveAdminIdByToken($token);
    }

    public function resolveActor(?Request $request = null): array
    {
        $request ??= request();
        $isAdminRequest = str_starts_with($request->path(), '/adminapi/');
        $actor = [
            'user_type' => $isAdminRequest ? 'admin' : 'guest',
            'user_id' => null,
            'admin_id' => null,
        ];

        if ($isAdminRequest) {
            if (!empty($request->admin_id)) {
                $actor['admin_id'] = (string) $request->admin_id;

                return $actor;
            }

            $adminId = $this->resolveAdminId($request);
            if ($adminId !== null) {
                $actor['admin_id'] = $adminId;
            }

            return $actor;
        }

        $webUser = $this->resolveWebUser($request);
        if ($webUser) {
            return [
                'user_type' => 'user',
                'user_id' => (string) $webUser->id,
                'admin_id' => null,
            ];
        }

        $apiUserId = $this->resolveApiUserId($request);
        if ($apiUserId !== null) {
            return [
                'user_type' => 'user',
                'user_id' => $apiUserId,
                'admin_id' => null,
            ];
        }

        return $actor;
    }

    public function resolveUploadActor(?Request $request = null, ?string $adminPermissionPath = null): ?array
    {
        $request ??= request();
        $token = $this->resolveAuthorizationToken($request);
        if ($token !== null) {
            $adminId = $this->resolveAdminId($request);
            if ($adminId !== null) {
                if ($adminPermissionPath !== null && !$this->adminPermissionService->hasPathPermission($adminId, $adminPermissionPath)) {
                    throw new BusinessException('暂无上传权限', 403);
                }

                return [
                    'type' => 'admin',
                    'id' => $adminId,
                ];
            }

            $apiUserId = $this->resolveApiUserId($request);
            if ($apiUserId !== null) {
                return [
                    'type' => 'user',
                    'id' => $apiUserId,
                ];
            }

            return null;
        }

        $webUser = $this->resolveWebUser($request);

        if ($webUser) {
            return [
                'type' => 'user',
                'id' => (string) $webUser->id,
            ];
        }

        return null;
    }

    private function resolveAuthorizationToken(?Request $request = null): ?string
    {
        $request ??= request();
        $token = trim((string) $request->header('Authorization', ''));
        if ($token === '') {
            $token = trim((string) $request->header('authorization', ''));
        }

        return $token === '' ? null : $token;
    }
}
