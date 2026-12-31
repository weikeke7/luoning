<?php

namespace app\model;

class UserExperienceLogModel extends BaseModel
{
    protected $table = 'user_experience_log';

    protected $casts = [
        'change_value' => 'integer',
        'before_value' => 'integer',
        'after_value' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function rule()
    {
        return $this->belongsTo(UserExperienceRuleModel::class, 'rule_id');
    }
}
