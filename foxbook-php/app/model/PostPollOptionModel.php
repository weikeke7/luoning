<?php

namespace app\model;

class PostPollOptionModel extends BaseModel
{
    protected $table = 'post_poll_option';

    protected $casts = [
        'sort' => 'integer',
        'vote_count' => 'integer',
        'image_tags' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function poll()
    {
        return $this->belongsTo(PostPollModel::class, 'poll_id');
    }
}
