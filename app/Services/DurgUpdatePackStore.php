<?php

namespace App\Services;

use App\Models\UpdatePack;
use App\Support\DurgAudit;
use Symfony\Component\Process\Process;

/**
 * DURG-CMS 3.2: keep update packs for pushing to the units. Before a pack is accepted it gets the same layout
 * checks the unit makes (the unit checks again, with the signatures, before it installs anything):
 *   signatures  a tar.gz from durg-sigpack.sh: plain files and directories only, no absolute or ".." paths,
 *               SHA256SUMS and PACK-INFO present
 *   firmware    a tar from durg-updatepack.sh: only UPDATE-INFO, SHA256SUMS[.sig] and the signed base, kernel
 *               and packages sets; UPDATE-INFO names DURG-FW and the core release it installs
 */
class DurgUpdatePackStore
{
    private const FW_NAMES = '#^(\./|(\./)?(UPDATE-INFO|SHA256SUMS|SHA256SUMS\.sig|sets/?|sets/(base|kernel)-[0-9A-Za-z._-]+\.txz(\.sig)?|sets/packages-[0-9A-Za-z._-]+\.tar(\.sig)?))$#';

    /**
     * $move: $file is a temporary file of ours in UpdatePack::dir($kind) (durgctl's stdin import): it is renamed
     * into place instead of copied, so a firmware pack of several GB needs its size in free space once, not twice.
     * $expect: the SHA-256 the pack must have (from its .sha256 file); checked before anything is stored.
     */
    public function import(string $kind, string $file, string $name, ?string $by = null, bool $move = false, ?string $expect = null): UpdatePack
    {
        if (!isset(UpdatePack::KINDS[$kind])) {
            throw new \RuntimeException('Unknown pack kind.');
        }
        $size = @filesize($file);
        if (!$size) {
            throw new \RuntimeException('The file is empty or cannot be read.');
        }
        if ($size > UpdatePack::KINDS[$kind]['max']) {
            throw new \RuntimeException(sprintf('This pack is too large (at most %d GB).', UpdatePack::KINDS[$kind]['max'] / 1073741824));
        }
        $z = $kind === 'signatures' ? 'z' : '';
        foreach (preg_split('/\R/', trim($this->tar(["-tv{$z}f", $file], 'not a readable ' . ($z ? 'tar.gz' : 'tar')))) as $l) {
            if ($l !== '' && !in_array($l[0], ['-', 'd'], true)) {
                throw new \RuntimeException('The pack holds links or special files; refused.');
            }
        }
        $raw = array_values(array_filter(preg_split('/\R/', trim($this->tar(["-t{$z}f", $file], 'not readable'))), 'strlen'));
        foreach ($raw as $p) {
            if (str_starts_with($p, '/') || preg_match('#(^|/)\.\.(/|$)#', $p)) {
                throw new \RuntimeException('The pack holds absolute or ".." paths; refused.');
            }
            if ($kind === 'firmware' && !preg_match(self::FW_NAMES, $p)) {
                throw new \RuntimeException("Unexpected file in a firmware update pack: {$p}");
            }
        }
        $paths = array_map(fn ($p) => preg_replace('#^\./#', '', $p), $raw);
        $infoName = $kind === 'signatures' ? 'PACK-INFO' : 'UPDATE-INFO';
        foreach (['SHA256SUMS', $infoName] as $need) {
            if (!in_array($need, $paths, true)) {
                throw new \RuntimeException("The pack has no {$need}; it was not made by " . ($kind === 'signatures' ? 'durg-sigpack.sh' : 'durg-updatepack.sh') . '.');
            }
        }
        $member = in_array('./' . $infoName, $raw, true) ? './' . $infoName : $infoName;
        $info = [];
        foreach (preg_split('/\R/', $this->tar(["-x{$z}Of", $file, $member], "cannot read {$infoName}")) as $l) {
            if (preg_match('/^([a-z0-9_]{1,48})=(.{0,300})$/', trim($l), $m) && !preg_match('/(token|key|secret|password)/', $m[1])) {
                $info[$m[1]] = $m[2];
            }
        }
        if ($kind === 'firmware') {
            if (($info['product'] ?? '') !== 'DURG-FW' || !preg_match('/^[0-9][0-9A-Za-z._,-]{0,39}$/', $info['core_release'] ?? '')) {
                throw new \RuntimeException('UPDATE-INFO does not name DURG-FW and a core release.');
            }
            $rel = $info['set_release'] ?? '';
            $arch = $info['arch'] ?? '';
            foreach (["sets/base-{$rel}-{$arch}.txz", "sets/kernel-{$rel}-{$arch}.txz", "sets/packages-{$rel}-{$arch}.tar"] as $set) {
                if (!in_array($set, $paths, true) || !in_array($set . '.sig', $paths, true)) {
                    throw new \RuntimeException("The pack lacks {$set} or its signature; the unit would refuse it.");
                }
            }
            $info['signed'] = in_array('SHA256SUMS.sig', $paths, true) ? '1' : '0';
        }

        $sha = hash_file('sha256', $file);
        if ($expect !== null && $expect !== '' && !hash_equals(strtolower($expect), (string) $sha)) {
            throw new \RuntimeException('SHA-256 does not match the expected value: the pack is damaged or not the one you meant.');
        }
        if ($existing = UpdatePack::where('kind', $kind)->where('sha256', $sha)->first()) {
            return $existing;
        }
        $dir = UpdatePack::dir($kind);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $pack = new UpdatePack(['kind' => $kind, 'name' => mb_substr(preg_replace('/[^\w.\- ]/u', '_', basename($name)), 0, 200),
            'sha256' => $sha, 'size' => $size, 'info' => $info, 'imported_by' => $by]);
        $dest = $pack->path();
        $stored = $move ? @rename($file, $dest) : (@copy($file, $dest) && hash_file('sha256', $dest) === $sha);
        if (!$stored) {
            @unlink($dest);
            throw new \RuntimeException('Cannot store the pack (disk full?).');
        }
        @chmod($dest, 0640);
        $pack->save();
        DurgAudit::log('updatepack.import', ['kind' => $kind, 'pack' => $pack->id, 'name' => $pack->name, 'sha256' => $sha, 'size' => $size, 'by' => $by]);
        return $pack;
    }

    private function tar(array $args, string $error): string
    {
        $p = new Process(array_merge(['tar'], $args));
        $p->setTimeout(1800);
        $p->run();
        if (!$p->isSuccessful()) {
            throw new \RuntimeException('The file is ' . $error . '.');
        }
        return $p->getOutput();
    }
}
