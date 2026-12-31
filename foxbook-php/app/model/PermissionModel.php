<?php

namespace app\model;

class PermissionModel extends BaseModel
{
    /**
     * 与模型关联的表名
     *
     * @var string
     */
    protected $table = 'admins_permission';

    protected $casts = [
        'meta' => 'json',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}