<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\model;

class PostModel extends BaseModel
{
    public const STATUS_OFF_SHELF = 0;
    public const STATUS_ON_SHELF = 1;

    protected $table = 'post';
    protected $hidden = ['post_type'];

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'top_at' => 'timestamp',
        'media' => 'array',
        'media_tags' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function discuss()
    {
        return $this->belongsTo(DiscussModel::class, 'discuss_id');
    }

    public function poll()
    {
        return $this->hasOne(PostPollModel::class, 'post_id');
    }
}
