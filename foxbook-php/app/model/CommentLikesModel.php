<?php

namespace app\model;

class CommentLikesModel extends BaseModel
{
    protected $table = 'comment_likes';

    public function comment()
    {
        return $this->belongsTo(CommentsModel::class, 'comment_id');
    }

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }
}
