<?php

namespace App\Console\Commands;

use App\Services\ExposureService;
use App\Services\VulnerabilityIntel;
use Illuminate\Console\Command;

/** DURG-CMS 3.3: durgctl intel-key FILE.pub, durgctl intel-import PACK.tgz ("-" reads from stdin) */
class DurgIntel extends Command
{
    protected $signature = 'durg:intel {action : key or import} {file : the file, or - for stdin}';

    protected $description = 'Install the signing key for vulnerability packs, or import a signed pack.';

    public function handle(VulnerabilityIntel $intel, ExposureService $exposure): int
    {
        ini_set('memory_limit', '1G');
        $file = (string) $this->argument('file');
        $tmp = null;
        try {
            if ($file === '-') {
                $file = $tmp = (string) tempnam(sys_get_temp_dir(), 'intel');
                $out = fopen($tmp, 'wb');
                if (! $out || stream_copy_to_stream(STDIN, $out, 104857601) > 104857600) {
                    throw new \RuntimeException('The file is too large.');
                }
                fclose($out);
            }
            if ($this->argument('action') === 'key') {
                $this->info('installed; SHA-256 of the key: '.$intel->installKey((string) file_get_contents($file)));
            } elseif ($this->argument('action') === 'import') {
                $i = $intel->import($file);
                $this->info("imported: pack of {$i['created']}, {$i['advisories']} advisories, {$i['kev']} exploited vulnerabilities");
                $this->line($exposure->matchAll().' firewalls compared');
            } else {
                throw new \RuntimeException('action must be key or import');
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('refused: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($tmp) {
                @unlink($tmp);
            }
        }
    }
}
