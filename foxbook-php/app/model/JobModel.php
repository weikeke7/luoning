<?php

namespace app\model;

class JobModel extends BaseModel
{
    const STATUS_PENDING = 10;   // 待审核
    const STATUS_ACTIVE = 20;    // 招聘中
    const STATUS_FINISHED = 40;  // 已结束
    const STATUS_OFF_SHELF = 50; // 已下架
    const STATUS_REJECTED = 60;  // 已驳回

    const TYPE_PART_TIME = 1; // 兼职
    const TYPE_FULL_TIME = 2; // 全职
    const TYPE_TEMPORARY = 3; // 临时工

    const SALARY_MONTH = 1;
    const SALARY_DAY = 2;
    const SALARY_HOUR = 3;
    const SALARY_NEGOTIABLE = 4;

    public static array $typeMap = [
        self::TYPE_PART_TIME => '兼职',
        self::TYPE_FULL_TIME => '全职',
        self::TYPE_TEMPORARY => '临时工',
    ];

    public static array $categoryMap = [
        1 => '餐饮服务',
        2 => '零售促销',
        3 => '教师家教',
        4 => '司机物流',
        5 => '文员客服',
        6 => '技工普工',
        7 => '其他',
    ];

    public static array $salaryUnitMap = [
        self::SALARY_MONTH => '月',
        self::SALARY_DAY => '天',
        self::SALARY_HOUR => '小时',
        self::SALARY_NEGOTIABLE => '面议',
    ];

    public static array $statusMap = [
        self::STATUS_PENDING => '待审核',
        self::STATUS_ACTIVE => '招聘中',
        self::STATUS_FINISHED => '已结束',
        self::STATUS_OFF_SHELF => '已下架',
        self::STATUS_REJECTED => '已驳回',
    ];

    protected $table = 'job';

    // 联系方式只在登录后的详情接口按权限返回，列表与普通序列化绝不带出
    protected $hidden = ['contact'];

    protected $casts = [
        'type' => 'integer',
        'category' => 'integer',
        'salary' => 'integer',
        'salary_unit' => 'integer',
        'headcount' => 'integer',
        'status' => 'integer',
        'view_count' => 'integer',
        'favorite_count' => 'integer',
        'message_count' => 'integer',
        'apply_count' => 'integer',
        'images' => 'array',
        'image_tags' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    protected $appends = ['salary_yuan', 'salary_text', 'type_text', 'category_text', 'status_text'];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function favorites()
    {
        return $this->hasMany(JobFavoriteModel::class, 'item_id');
    }

    public function messages()
    {
        return $this->hasMany(JobMessageModel::class, 'item_id');
    }

    public function applications()
    {
        return $this->hasMany(JobApplicationModel::class, 'job_id');
    }

    public function getSalaryYuanAttribute(): string
    {
        return number_format(((int) $this->salary) / 100, 2, '.', '');
    }

    public function getSalaryTextAttribute(): string
    {
        $unit = (int) $this->salary_unit;
        if ($unit === self::SALARY_NEGOTIABLE || (int) $this->salary <= 0) {
            return '面议';
        }
        $suffix = self::$salaryUnitMap[$unit] ?? '';
        return '¥' . $this->salary_yuan . '/' . $suffix;
    }

    public function getTypeTextAttribute(): string
    {
        return self::$typeMap[(int) $this->type] ?? '';
    }

    public function getCategoryTextAttribute(): string
    {
        return self::$categoryMap[(int) $this->category] ?? '';
    }

    public function getStatusTextAttribute(): string
    {
        return self::$statusMap[(int) $this->status] ?? '';
    }
}