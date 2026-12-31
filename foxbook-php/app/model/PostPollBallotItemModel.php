<?php

namespace app\model;

class PostPollBallotItemModel extends BaseModel
{
    protected $table = 'post_poll_ballot_item';

    public function ballot()
    {
        return $this->belongsTo(PostPollBallotModel::class, 'ballot_id');
    }

    public function option()
    {
        return $this->belongsTo(PostPollOptionModel::class, 'option_id');
    }
}
