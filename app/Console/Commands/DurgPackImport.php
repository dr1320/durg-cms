<?php

namespace App\Console\Commands;

use App\Models\UpdatePack;
use App\Services\DurgUpdatePackStore;
use Illuminate\Console\Command;

/**
 * DURG-CMS 3.2: import an update pack brought to the DURG-CMS host on verified media.
 *   durgctl sigpack-import PACK.tgz    signature pack (durg-sigpack.sh)
 *   durgctl fwpack-import  PACK.tar    offline firmware update pack (durg-updatepack.sh)
 * "-" reads the pack from stdin (durgctl streams it into the container; nothing is mounted).
 */
class DurgPackImport extends Command
{
    protected $signature = 'durg:pack-import {kind : signatures or firmware} {file : the pack, or - for stdin}
        {--name= : name shown in DURG-CMS} {--sha256= : expected SHA-256 (from the .sha256 file that came with the pack)}';
    protected $description = 'Import a signature pack or an offline firmware update pack for pushing to the units.';

    public function handle(DurgUpdatePackStore $store): int
    {
        $kind = (string) $this->argument('kind');
        if (!isset(UpdatePack::KINDS[$kind])) {
            $this->error('kind must be signatures or firmware');
            return self::FAILURE;
        }
        $max = UpdatePack::KINDS[$kind]['max'];
        $file = (string) $this->argument('file');
        $tmp = null;
        if ($file === '-') {
            // in the pack directory itself, so the store can rename it into place (one copy on disk, not two)
            $dir = UpdatePack::dir($kind);
            if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
                $this->error('Cannot create ' . $dir);
                return self::FAILURE;
            }
            $tmp = tempnam($dir, '.incoming-');
            $in = fopen('php://stdin', 'rb');
            $out = fopen($tmp, 'wb');
            $n = stream_copy_to_stream($in, $out, $max + 1);
            fclose($in);
            fclose($out);
            if ($n > $max) {
                @unlink($tmp);
                $this->error('The pack is too large.');
                return self::FAILURE;
            }
            $file = $tmp;
        }
        try {
            $want = strtolower(trim((string) $this->option('sha256')));
            $name = (string) ($this->option('name') ?: ($tmp ? $kind . '-pack' : basename($file)));
            $pack = $store->import($kind, $file, $name, 'durgctl (host)', $tmp !== null, $want);
            $this->info("imported ({$kind}): {$pack->name}");
            $this->line("  sha256  {$pack->sha256}");
            $this->line('  size    ' . number_format($pack->size) . ' bytes');
            $this->line('  content ' . ($pack->summary() ?: '-'));
            $this->line('Push it from Updates > ' . UpdatePack::KINDS[$kind]['label'] . '.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('refused: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
