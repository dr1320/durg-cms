<?php

namespace App\Console\Commands;

use App\Support\DurgAudit;
use App\Support\DurgLockout;
use Illuminate\Console\Command;

/** durgctl unlock <address> | --all | --list   (DURG-FW: durg-ratelimit unlock) */
class DurgUnlock extends Command
{
    protected $signature = 'durg:unlock {address?} {--all} {--list}';
    protected $description = 'List or release addresses locked out after failed sign-ins';

    public function handle(): int
    {
        if ($this->option('list') || (!$this->argument('address') && !$this->option('all'))) {
            $b = DurgLockout::blocked();
            if (!$b) {
                $this->info('No address is locked out.');
            }
            foreach ($b as $ip => $until) {
                $this->line(sprintf('%-40s locked for %d more minute(s)', $ip, (int) ceil(($until - time()) / 60)));
            }
            return 0;
        }
        $address = $this->option('all') ? null : (string) $this->argument('address');
        if ($address !== null && filter_var($address, FILTER_VALIDATE_IP) === false) {
            $this->error('Not an IP address: ' . $address);
            return 1;
        }
        $done = DurgLockout::unlock($address);
        DurgAudit::log('unlock', ['addresses' => $done, 'by' => 'console']);
        $this->info($done ? 'Released: ' . implode(', ', $done) : 'Nothing to release.');
        return 0;
    }
}
