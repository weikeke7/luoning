<?php

namespace app\model;

class ContentModerationLogModel extends BaseModel
{
    protected $table = 'content_moderation_log';

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}
