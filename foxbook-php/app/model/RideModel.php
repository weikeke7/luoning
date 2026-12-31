<?php

namespace app\model;

class RideModel extends BaseModel
{
    const STATUS_PENDING = 10;   // 待审核
    const STATUS_ACTIVE = 20;    // 拼车中
    const STATUS_FINISHED = 40;  // 已结束
    const STATUS_OFF_SHELF = 50; // 已下架
    const STATUS_REJECTED = 60;  // 已驳回

    const TYPE_DRIVER = 1; // 车找人
    const TYPE_PASSENGER = 2; // 人找车

    public static array $typeMap = [
        self::TYPE_DRIVER => '车找人',
        self::TYPE_PASSENGER => '人找车',
    ];

    public static array $statusMap = [
        self::STATUS_PENDING => '待审核',
        self::STATUS_ACTIVE => '拼车中',
        self::STATUS_FINISHED => '已结束',
        self::STATUS_OFF_SHELF => '已下架',
        self::STATUS_REJECTED => '已驳回',
    ];

    protected $table = 'ride';

    // 联系方式只在登录后的详情接口按权限返回，列表与普通序列化绝不带出
    protected $hidden = ['contact'];

    protected $casts = [
        'type' => 'integer',
        'depart_time' => 'timestamp',
        'seats' => 'integer',
        'fee' => 'integer',
        'status' => 'integer',
        'view_count' => 'integer',
        'favorite_count' => 'integer',
        'message_count' => 'integer',
        'images' => 'array',
        'image_tags' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    protected $appends = ['fee_yuan', 'type_text', 'status_text'];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function favorites()
    {
        return $this->hasMany(RideFavoriteModel::class, 'item_id');
    }

    public function messages()
    {
        return $this->hasMany(RideMessageModel::class, 'item_id');
    }

    public function getFeeYuanAttribute(): string
    {
        return number_format(((int) $this->fee) / 100, 2, '.', '');
    }

    public function getTypeTextAttribute(): string
    {
        return self::$typeMap[(int) $this->type] ?? '';
    }

    public function getStatusTextAttribute(): string
    {
        return self::$statusMap[(int) $this->status] ?? '';
    }
}