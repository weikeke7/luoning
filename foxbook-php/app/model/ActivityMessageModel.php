<?php

namespace app\model;

class ActivityMessageModel extends BaseModel
{
    protected $table = 'activity_message';

    public const CONTENT_TYPE_URL = 1;
    public const CONTENT_TYPE_RICHTEXT = 2;

    public const TARGET_TYPE_ALL = 1;
    public const TARGET_TYPE_USERS = 2;

    public const STATUS_PENDING = 0;
    public const STATUS_SENT = 1;
    public const STATUS_FAILED = 2;
    public const STATUS_OFFLINE = 3;

    protected $casts = [
        'content_type' => 'integer',
        'target_type' => 'integer',
        'status' => 'integer',
        'recipient_count' => 'integer',
        'target_user_ids' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'sent_at' => 'timestamp',
    ];

    protected $appends = [
        'content_type_text',
        'target_type_text',
        'status_text',
    ];

    public function creator()
    {
        return $this->belongsTo(AdminsModel::class, 'created_by');
    }

    public function deliveries()
    {
        return $this->hasMany(MessageModel::class, 'activity_message_id');
    }

    public function getContentTypeTextAttribute(): string
    {
        return match ((int) $this->content_type) {
            self::CONTENT_TYPE_URL => '链接跳转',
            self::CONTENT_TYPE_RICHTEXT => '富文本',
            default => '未知',
        };
    }

    public function getTargetTypeTextAttribute(): string
    {
        return match ((int) $this->target_type) {
            self::TARGET_TYPE_ALL => '全部用户',
            self::TARGET_TYPE_USERS => '指定用户',
            default => '未知',
        };
    }

    public function getStatusTextAttribute(): string
    {
        return match ((int) $this->status) {
            self::STATUS_PENDING => '待发送',
            self::STATUS_SENT => '已发送',
            self::STATUS_FAILED => '发送失败',
            self::STATUS_OFFLINE => '已下架',
            default => '未知',
        };
    }
}
