<?php

namespace app\model;

class MediaCheckTaskModel extends BaseModel
{
    public const TARGET_POST_MEDIA = 1;
    public const TARGET_POLL_OPTION_IMAGE = 2;
    public const TARGET_SECONDHAND_IMAGE = 3;
    public const TARGET_RIDE_IMAGE = 4;
    public const TARGET_JOB_IMAGE = 5;

    protected $table = 'media_check_task';
}
