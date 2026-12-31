<?php

namespace App\Jobs;

use App\Models\ChangePlanTarget;
use App\Services\ChangePusher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** DURG-CMS 3.3: pushes one firewall of an approved plan (the queue repeats jobs that run longer than 90 s) */
class PushChangePlanJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public ChangePlanTarget $target) {}

    public function handle(ChangePusher $pusher): void
    {
        $pusher->push($this->target);
    }

    public function failed(?\Throwable $e): void
    {
        $t = $this->target->fresh();
        if ($t && in_array($t->status, ['queued', 'pushing'], true)) {
            app(ChangePusher::class)->finish($t, 'failed', 'The push was interrupted: '.($e?->getMessage() ?? 'unknown').' Check this firewall now.');
        }
    }
}
