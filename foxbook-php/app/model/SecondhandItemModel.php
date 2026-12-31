<?php

namespace app\model;

class SecondhandItemModel extends BaseModel
{
    const STATUS_PENDING = 10;   // 待审核
    const STATUS_ON_SALE = 20;   // 在售
    const STATUS_TRADING = 30;   // 交易中（预留，当前流程不流转到此状态）
    const STATUS_SOLD = 40;      // 已售出
    const STATUS_OFF_SHELF = 50; // 已下架
    const STATUS_REJECTED = 60;  // 已驳回

    const CONDITION_NEW = 1;
    const CONDITION_LIKE_NEW = 2;
    const CONDITION_LIGHT_USED = 3;
    const CONDITION_HEAVY_USED = 4;

    const TRADE_FACE_TO_FACE = 1;
    const TRADE_MAIL = 2;
    const TRADE_BOTH = 3;

    public static array $conditionMap = [
        self::CONDITION_NEW => '全新',
        self::CONDITION_LIKE_NEW => '几乎全新',
        self::CONDITION_LIGHT_USED => '轻微使用',
        self::CONDITION_HEAVY_USED => '明显使用',
    ];

    public static array $tradeModeMap = [
        self::TRADE_FACE_TO_FACE => '面交',
        self::TRADE_MAIL => '邮寄',
        self::TRADE_BOTH => '面交/邮寄',
    ];

    public static array $statusMap = [
        self::STATUS_PENDING => '待审核',
        self::STATUS_ON_SALE => '在售',
        self::STATUS_TRADING => '交易中',
        self::STATUS_SOLD => '已售出',
        self::STATUS_OFF_SHELF => '已下架',
        self::STATUS_REJECTED => '已驳回',
    ];

    protected $table = 'secondhand_item';

    // 联系方式只在登录后的详情接口按权限返回，列表与普通序列化绝不带出
    protected $hidden = ['contact'];

    protected $casts = [
        'price' => 'integer',
        'condition_level' => 'integer',
        'trade_mode' => 'integer',
        'status' => 'integer',
        'view_count' => 'integer',
        'favorite_count' => 'integer',
        'message_count' => 'integer',
        'images' => 'array',
        'image_tags' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    protected $appends = ['price_yuan', 'condition_text', 'trade_mode_text', 'status_text'];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function category()
    {
        return $this->belongsTo(SecondhandCategoryModel::class, 'category_id');
    }

    public function favorites()
    {
        return $this->hasMany(SecondhandFavoriteModel::class, 'item_id');
    }

    public function messages()
    {
        return $this->hasMany(SecondhandMessageModel::class, 'item_id');
    }

    public function getPriceYuanAttribute(): string
    {
        return number_format(((int) $this->price) / 100, 2, '.', '');
    }

    public function getConditionTextAttribute(): string
    {
        return self::$conditionMap[(int) $this->condition_level] ?? '';
    }

    public function getTradeModeTextAttribute(): string
    {
        return self::$tradeModeMap[(int) $this->trade_mode] ?? '';
    }

    public function getStatusTextAttribute(): string
    {
        return self::$statusMap[(int) $this->status] ?? '';
    }
}
