<?php

namespace app\model;

class RegionModel extends BaseModel
{
    protected $table = 'region';
    protected $primaryKey = 'region_code';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $casts = [
        'region_level' => 'integer',
        'status' => 'integer',
    ];
}
