<?php

namespace app\model;

class PostPollModel extends BaseModel
{
    public const STATUS_ACTIVE = 1;
    public const STATUS_CLOSED = 2;

    public const RESULT_ALWAYS = 1;
    public const RESULT_AFTER_VOTE = 2;
    public const RESULT_AFTER_END = 3;

    protected $table = 'post_poll';

    protected $casts = [
        'min_choices' => 'integer',
        'max_choices' => 'integer',
        'result_visibility' => 'integer',
        'status' => 'integer',
        'participant_count' => 'integer',
        'end_at' => 'timestamp',
        'closed_at' => 'timestamp',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function post()
    {
        return $this->belongsTo(PostModel::class, 'post_id');
    }

    public function options()
    {
        return $this->hasMany(PostPollOptionModel::class, 'poll_id')
            ->orderBy('sort')
            ->orderBy('created_at');
    }

    public function ballots()
    {
        return $this->hasMany(PostPollBallotModel::class, 'poll_id');
    }
}
