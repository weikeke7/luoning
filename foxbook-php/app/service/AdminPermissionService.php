<?php

namespace app\service;

use app\model\AdminsModel;
use app\model\PermissionModel;
use app\model\RolePermissionModel;
use app\model\RolesModel;
use support\Redis;

class AdminPermissionService
{
    public function resolveAdminIdByToken(?string $token): ?string
    {
        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }

        $adminId = Redis::get($token);
        if (!$adminId) {
            return null;
        }

        return AdminsModel::where('id', $adminId)->exists() ? (string) $adminId : null;
    }

    public function hasPathPermission(string $adminId, string $path, array $whitelist = []): bool
    {
        $path = trim($path);
        if ($path === '') {
            return false;
        }

        if (in_array($path, $whitelist, true)) {
            return true;
        }

        $admin = AdminsModel::find($adminId);
        if (!$admin) {
            return false;
        }

        $role = RolesModel::find($admin->role_id);
        if (!$role) {
            return false;
        }

        if ((int) $role->is_founder === 1) {
            return true;
        }

        $permission = PermissionModel::where('path', $path)
            ->where('type', 2)
            ->first();

        if (!$permission) {
            return false;
        }

        return RolePermissionModel::where('role_id', $admin->role_id)
            ->where('menu_id', $permission->id)
            ->exists();
    }
}
