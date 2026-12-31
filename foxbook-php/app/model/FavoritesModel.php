<?php
/**
 * 作者：云喵软件开发工作室
 * 官网：https://www.meoyun.com
 */

namespace app\model;

class FavoritesModel extends BaseModel
{
    protected $table = 'favorites';

    public function post()
    {
        return $this->belongsTo(PostModel::class, 'post_id');
    }

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }
}