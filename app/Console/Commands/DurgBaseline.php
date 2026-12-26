<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use Illuminate\Console\Command;

/** DURG-CMS 2.7.0: the DURG-FW release every unit should run (site status board, durgctl sites). */
class DurgBaseline extends Command
{
    protected $signature = 'durg:baseline {release? : e.g. 4.0.119 (DURG-FW 26.7.4_119 and later) or 26.7.4_118; "none" removes it}';

    protected $description = 'Show or set the expected DURG-FW release of the fleet';

    public function handle(): int
    {
        $r = $this->argument('release');
        if ($r === null) {
            $v = SystemSetting::where('key', 'durg_baseline_release')->value('value');
            $this->line($v ? "Baseline release: $v" : 'No baseline: the status board compares with the release most units run.');
            return 0;
        }
        if ($r === 'none') {
            SystemSetting::where('key', 'durg_baseline_release')->delete();
            $this->info('Baseline removed.');
            return 0;
        }
        if (!preg_match('/\A\d+\.\d+(\.\d+)?(_\d+)?\z/', $r)) {
            $this->error('A release looks like 26.7.4_118.');
            return 1;
        }
        SystemSetting::updateOrCreate(['key' => 'durg_baseline_release'], ['value' => $r]);
        $this->info("Baseline release: $r");
        return 0;
    }
}
