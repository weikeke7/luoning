<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\model;

class CommentsModel extends BaseModel
{
    public const STATUS_OFF_SHELF = 0;
    public const STATUS_ON_SHELF = 1;

    protected $table = 'comments';

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'like_count' => 'integer',
        'reply_count' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function to_user()
    {
        return $this->belongsTo(UsersModel::class, 'to_user_id');
    }

    public function post()
    {
        return $this->belongsTo(PostModel::class, 'post_id');
    }

    public function parent()
    {
        return $this->belongsTo(CommentsModel::class, 'parent_id');
    }

    public function root()
    {
        return $this->belongsTo(CommentsModel::class, 'root_id');
    }

    public function replies()
    {
        return $this->hasMany(CommentsModel::class, 'parent_id', 'id')->orderBy('created_at', 'asc');
    }

    public function commentLikes()
    {
        return $this->hasMany(CommentLikesModel::class, 'comment_id', 'id');
    }
}
