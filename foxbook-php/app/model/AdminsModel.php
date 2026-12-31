<?php

namespace app\model;

class AdminsModel extends BaseModel
{
    /**
     * 与模型关联的表名
     *
     * @var string
     */
    protected $table = 'admins';

    protected $hidden = ['password'];
    
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'last_login_time' => 'date:Y-m-d H:i:s',
    ];
    
    /**
     * 获取用户关联的角色
     */
    public function role()
    {
        return $this->belongsTo(RolesModel::class, 'role_id', 'id');
    }
}