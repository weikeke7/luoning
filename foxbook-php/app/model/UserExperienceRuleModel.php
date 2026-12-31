<?php

namespace app\model;

class UserExperienceRuleModel extends BaseModel
{
    protected $table = 'user_experience_rule';

    protected $casts = [
        'experience' => 'integer',
        'daily_limit_count' => 'integer',
        'daily_limit_experience' => 'integer',
        'status' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}
