<?php

namespace app\model;

class JobFavoriteModel extends BaseModel
{
    protected $table = 'job_favorite';

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function item()
    {
        return $this->belongsTo(JobModel::class, 'item_id');
    }

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }
}