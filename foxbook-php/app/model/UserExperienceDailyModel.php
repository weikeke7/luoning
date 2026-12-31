<?php

namespace app\model;

class UserExperienceDailyModel extends BaseModel
{
    protected $table = 'user_experience_daily';

    protected $casts = [
        'reward_count' => 'integer',
        'reward_experience' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}
