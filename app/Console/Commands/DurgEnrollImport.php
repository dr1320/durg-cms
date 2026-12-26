<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\DurgEnrollmentService;
use Illuminate\Console\Command;

/**
 * DURG-CMS 2.7.0: command-line route to the same import as the web page (Firewalls > Import enrollment file).
 * "durgctl enroll-import FILE.p7m --group NAME" pipes the file in on standard input (--company: old name, still accepted).
 */
class DurgEnrollImport extends Command
{
    protected $signature = 'durg:enroll-import
        {file=- : enrollment file, or - for standard input}
        {--group= : group name or id (needed for a new site when there is more than one group)}
        {--company= : old name of --group, still accepted}
        {--name= : firewall name (default: its host name)}
        {--address= : address / site location}
        {--force : accept a file older than the one already imported for the site}
        {--moved : confirm that a renewed firewall moved to the new management address}
        {--plaintext : accept a plaintext record (lab only)}
        {--dry-run : check the file, change nothing}';

    protected $description = 'Add or renew a DURG-FW from its enrollment file';

    public function handle(DurgEnrollmentService $svc): int
    {
        $f = (string) $this->argument('file');
        $bytes = $f === '-' ? (string) stream_get_contents(STDIN) : (is_readable($f) ? (string) file_get_contents($f) : '');
        if ($bytes === '') {
            $this->error('No enrollment file read.');
            return 1;
        }
        $company = null;
        if (($c = $this->option('group') ?? $this->option('company')) !== null) {
            $company = ctype_digit((string) $c) ? Company::find((int) $c) : Company::where('name', $c)->first();
            if (!$company) {
                $this->error("Group '$c' not found.");
                return 1;
            }
        } elseif (Company::count() === 1) {
            $company = Company::first();
        }
        try {
            $rec = $svc->read($bytes, (bool) $this->option('plaintext'));
            $this->line("  site {$rec['site_id']} ({$rec['site_type']}), host {$rec['hostname']}, {$rec['product']} {$rec['version']}, "
                . "{$rec['mgmt_url']}, API user expires {$rec['api_user_expires']}, tier " . ($rec['group_tier'] ?: 'manage'));
            if ($this->option('dry-run')) {
                $this->info('  dry run: the file is valid; nothing changed');
                return 0;
            }
            [$fw, $what] = $svc->apply($rec, $company, $this->option('name'), $this->option('address'), (bool) $this->option('force'), true, (bool) $this->option('moved'));
        } catch (\RuntimeException $e) {
            $this->error('  ' . $e->getMessage());
            return 1;
        }
        $this->info("  {$what}: firewall #{$fw->id} {$fw->name} (group " . ($fw->company->name ?? '?') . ')');
        $this->line('  Delete the enrollment file now: its key is in DURG-CMS.');
        return 0;
    }
}
