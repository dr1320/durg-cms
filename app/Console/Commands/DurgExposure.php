<?php

namespace App\Console\Commands;

use App\Models\Firewall;
use App\Services\ExposureService;
use Illuminate\Console\Command;

/** DURG-CMS 3.3: every night the package lists, the known vulnerabilities and the exposure scores */
class DurgExposure extends Command
{
    protected $signature = 'durg:exposure';

    protected $description = 'Read the package lists of the units and update vulnerabilities and exposure scores.';

    public function handle(ExposureService $exposure): int
    {
        ini_set('memory_limit', '1G');
        foreach (Firewall::orderBy('id')->get() as $fw) {
            foreach (['packages', 'score'] as $step) {
                try {
                    $exposure->{$step}($fw);
                } catch (\Throwable $e) {
                    $this->warn("{$fw->name}: {$step}: ".mb_substr($e->getMessage(), 0, 200));
                }
            }
        }
        $this->info($exposure->matchAll().' firewalls compared');

        return self::SUCCESS;
    }
}
