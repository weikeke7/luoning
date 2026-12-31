<?php

namespace app\process;

use app\service\ContentModerationRetryService;
use support\Log;
use Throwable;
use Workerman\Timer;

class ModerationRecovery
{
    public function onWorkerStart(): void
    {
        Timer::add(60, function () {
            try {
                (new ContentModerationRetryService())->recoverBatch(100);
            } catch (Throwable $e) {
                Log::error('审核恢复进程执行失败', ['exception' => get_class($e)]);
            }
        });
    }
}
