<?php

namespace App\Jobs;

use App\Models\ChangePlanTarget;
use App\Services\ChangePlanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** DURG-CMS 3.3: reads one firewall of a plan and computes its differences */
class PrepareChangePlanJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public ChangePlanTarget $target) {}

    public function handle(ChangePlanner $planner): void
    {
        if ($this->target->status === 'preparing') {
            $planner->prepare($this->target);
        }
    }

    public function failed(?\Throwable $e): void
    {
        $t = $this->target->fresh();
        if ($t && $t->status === 'preparing') {
            app(ChangePlanner::class)->refuse($t, 'The firewall could not be read: '.($e?->getMessage() ?? 'unknown'));
        }
    }
}
