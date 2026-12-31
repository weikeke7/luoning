<?php

namespace app\model;

class RideFavoriteModel extends BaseModel
{
    protected $table = 'ride_favorite';

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function item()
    {
        return $this->belongsTo(RideModel::class, 'item_id');
    }

    public function user()
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }
}