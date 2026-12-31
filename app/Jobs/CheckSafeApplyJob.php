<?php

namespace App\Jobs;

use App\Models\ChangePlanTarget;
use App\Services\ChangePusher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** DURG-CMS 3.3: the unit did not answer after a push; asks again until it answers or has taken the change back */
class CheckSafeApplyJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public ChangePlanTarget $target) {}

    public function handle(ChangePusher $pusher): void
    {
        $pusher->checkAgain($this->target);
    }

    public function failed(?\Throwable $e): void
    {
        (new PushChangePlanJob($this->target))->failed($e);
    }
}
