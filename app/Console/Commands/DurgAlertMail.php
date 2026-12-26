<?php

namespace App\Console\Commands;

use App\Services\DurgAlertMailer;
use Illuminate\Console\Command;

/* DURG-CMS 3.1: send the due alert mails (scheduled every 5 minutes; --digest daily at 08:00) */
class DurgAlertMail extends Command
{
    protected $signature = 'durg:alert-mail {--digest : send the daily summary of open warnings}';

    protected $description = 'Send due alert mails (critical at once, high grouped, warnings as a daily summary)';

    public function handle(): int
    {
        $m = new DurgAlertMailer;
        $this->option('digest') ? $m->runDigest() : $m->runImmediate();
        foreach ($m->sent as [$kind, $n, $to]) {
            $this->line("sent {$kind}: {$n} alert(s) to " . count($to) . ' recipient(s)');
        }
        if (! $m->sent) {
            $this->line('nothing to send');
        }

        return self::SUCCESS;
    }
}
