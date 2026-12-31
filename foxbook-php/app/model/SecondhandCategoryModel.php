<?php

namespace app\model;

class SecondhandCategoryModel extends BaseModel
{
    protected $table = 'secondhand_category';

    protected $casts = [
        'sort' => 'integer',
        'status' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function items()
    {
        return $this->hasMany(SecondhandItemModel::class, 'category_id');
    }
}