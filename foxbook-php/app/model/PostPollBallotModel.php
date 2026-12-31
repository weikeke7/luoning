<?php

namespace app\model;

class PostPollBallotModel extends BaseModel
{
    protected $table = 'post_poll_ballot';

    public function poll()
    {
        return $this->belongsTo(PostPollModel::class, 'poll_id');
    }

    public function items()
    {
        return $this->hasMany(PostPollBallotItemModel::class, 'ballot_id');
    }
}
