<?php

namespace App\Jobs;

use App\Models\Firewall;
use App\Services\DurgUnitReportCollector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** DURG-CMS 3.2.0-rc10: collect the archived Security reports of one unit (hourly). */
class CollectUnitReportsJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 300;
    public int $uniqueFor = 3300;

    public function __construct(public Firewall $firewall)
    {
    }

    public function uniqueId(): string
    {
        return 'firewall_unit_reports_' . $this->firewall->id;
    }

    public function handle(DurgUnitReportCollector $collector): void
    {
        try {
            $r = $collector->collect($this->firewall);
            Cache::put('unit_reports_status_' . $this->firewall->id, ['at' => now()->toIso8601String()] + $r, 86400);
        } catch (\Throwable $e) {
            Log::warning("Firewall [{$this->firewall->id}] unit reports not collected: " . $e->getMessage());
        }
    }
}
