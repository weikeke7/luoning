<?php

namespace app\model;

class UserLevelModel extends BaseModel
{
    protected $table = 'user_level';

    protected $casts = [
        'level' => 'integer',
        'min_experience' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}
