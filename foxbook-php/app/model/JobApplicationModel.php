<?php

namespace app\model;

class JobApplicationModel extends BaseModel
{
    const STATUS_PENDING = 0;   // 待处理
    const STATUS_ACCEPTED = 1;  // 合适
    const STATUS_REJECTED = 2;  // 不合适

    public static array $statusMap = [
        self::STATUS_PENDING => '待处理',
        self::STATUS_ACCEPTED => '合适',
        self::STATUS_REJECTED => '不合适',
    ];

    protected $table = 'job_application';

    protected $casts = [
        'status' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    protected $appends = ['status_text'];

    public function getStatusTextAttribute(): string
    {
        return self::$statusMap[(int) $this->status] ?? '';
    }

    public function job()
    {
        return $this->belongsTo(JobModel::class, 'job_id');
    }

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function employer()
    {
        return $this->belongsTo(UsersModel::class, 'employer_id');
    }
}