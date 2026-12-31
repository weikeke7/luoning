<?php

namespace app\model;

class SecondhandFavoriteModel extends BaseModel
{
    protected $table = 'secondhand_favorite';

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function item()
    {
        return $this->belongsTo(SecondhandItemModel::class, 'item_id');
    }

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }
}