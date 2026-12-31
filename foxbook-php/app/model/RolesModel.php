<?php

namespace app\model;

class RolesModel extends BaseModel
{
    protected $table = 'admins_roles';

    public function admins()
    {
        return $this->hasMany(AdminsModel::class, 'role_id', 'id');
    }

    public function menus()
    {
        // 角色和菜单的关联真实落在 admins_role_permission 表中。
        return $this->belongsToMany(PermissionModel::class, 'admins_role_permission', 'menu_id', 'role_id');
    }
}
