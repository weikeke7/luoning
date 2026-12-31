<?php

namespace app\model;

class ContentModerationTaskModel extends BaseModel
{
    protected $table = 'content_moderation_task';

    protected $casts = [
        'result' => 'array',
        'errors' => 'array',
        'attempts' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'submitted_at' => 'timestamp',
        'completed_at' => 'timestamp',
    ];
}
