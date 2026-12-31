<?php

namespace app\model;

class SecondhandMessageModel extends BaseModel
{
    protected $table = 'secondhand_message';

    protected $casts = [
        'is_read' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function item()
    {
        return $this->belongsTo(SecondhandItemModel::class, 'item_id');
    }

    public function fromUser()
    {
        return $this->belongsTo(UsersModel::class, 'from_user_id');
    }

    public function toUser()
    {
        return $this->belongsTo(UsersModel::class, 'to_user_id');
    }
}