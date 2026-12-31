<?php

namespace app\model;

use Webman\Exception\BusinessException;

class UsersModel extends BaseModel
{
    public const STATUS_NORMAL = 0;
    public const STATUS_DISABLED = -1;

    /**
     * 涓庢ā鍨嬪叧鑱旂殑琛ㄥ悕
     *
     * @var string
     */
    protected $table = 'users';

    /**
     * 闅愯棌鐨勫睘鎬?
     *
     * @var array
     */
    protected $hidden = ['password', 'openid', 'unionid'];
    protected $appends = ['auth_tags', 'admin_status'];

    protected $casts = [
        'experience' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function userLevel()
    {
        return $this->belongsTo(UserLevelModel::class, 'level_id');
    }

    public function authTagItems()
    {
        return $this->belongsToMany(AuthTagModel::class, 'user_auth_tag', 'user_id', 'tag_id')
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('name');
    }

    public function getAuthTagsAttribute(): array
    {
        if (!$this->relationLoaded('authTagItems')) {
            $this->load('authTagItems');
        }

        $items = [];
        foreach (($this->getRelation('authTagItems') ?? []) as $tag) {
            $items[] = [
                'id' => (string) $tag->id,
                'name' => (string) $tag->name,
                'color' => (string) ($tag->color ?: '#1677ff'),
            ];
        }

        return $items;
    }

    /**
     * 后台管理端仍使用 1/0 展示用户开关，这里统一输出兼容字段。
     */
    public function getAdminStatusAttribute(): int
    {
        return self::isDisabledStatus((int) $this->status) ? 0 : 1;
    }

    public static function isDisabledStatus(int $status): bool
    {
        return $status === self::STATUS_DISABLED;
    }

    public static function generateUniqueSn(): int
    {
        $timestamp = substr((string) time(), -6);
        $random = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $sn = (int) ($timestamp . $random);

        if (self::where('sn', $sn)->exists()) {
            return self::generateUniqueSn();
        }

        return $sn;
    }

    /**
     * 妫€鏌ョ敤鎴风姸鎬?
     * @param string $userId
     */
    public static function checkUser($userId)
    {
        $user = self::find($userId);
        if ($user) {
            if (self::isDisabledStatus((int) $user->status)) {
                throw new BusinessException('璇ョ敤鎴峰凡琚鐢紝璇疯仈绯荤鐞嗗憳!', 400);
            }

            return $user;
        }

        throw new BusinessException('璇ョ敤鎴蜂笉瀛樺湪!', 400);
    }
}
