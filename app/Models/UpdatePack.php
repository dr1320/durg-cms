<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * DURG-CMS 3.2: an update pack imported on the DURG-CMS host for pushing to the units.
 *   signatures  IDS rules and antivirus databases (durg-sigpack.sh), installed with sigload.sh
 *   firmware    an offline firmware update (durg-updatepack.sh): the signed base, kernel and packages sets
 * The file is kept in storage/app/updates/<kind>/<sha256>.<ext>.
 */
class UpdatePack extends Model
{
    public const KINDS = [
        'signatures' => ['ext' => 'tgz', 'api' => 'sigpack', 'max' => 1073741824, 'label' => 'Signature packs'],
        'firmware' => ['ext' => 'tar', 'api' => 'fwupdate', 'max' => 8589934592, 'label' => 'Firmware updates'],
    ];

    protected $fillable = ['kind', 'name', 'sha256', 'size', 'info', 'imported_by'];

    protected $casts = ['info' => 'array', 'size' => 'integer'];

    public static function dir(string $kind): string
    {
        return storage_path('app/updates/' . $kind);
    }

    public function path(): string
    {
        return self::dir($this->kind) . '/' . $this->sha256 . '.' . self::KINDS[$this->kind]['ext'];
    }

    public function apiBase(): string
    {
        return '/api/durgcms/' . self::KINDS[$this->kind]['api'];
    }

    public function pushes()
    {
        return $this->hasMany(UpdatePackPush::class);
    }

    /** the core release a firmware pack installs (e.g. 26.7.4_129) */
    public function target(): ?string
    {
        return $this->kind === 'firmware' ? ($this->info['core_release'] ?? null) : null;
    }

    /** short description of what the pack holds */
    public function summary(): string
    {
        $i = $this->info ?? [];
        $p = [];
        if ($this->kind === 'firmware') {
            if (!empty($i['product_version'])) {
                $p[] = 'DURG-FW ' . $i['product_version'];
            }
            if (!empty($i['core_release'])) {
                $p[] = 'release ' . $i['core_release'];
            }
            if (!empty($i['arch'])) {
                $p[] = $i['arch'];
            }
        }
        if (!empty($i['created'])) {
            $p[] = 'made ' . $i['created'];
        }
        if (isset($i['suricata_rules'])) {
            $rules = (int) $i['suricata_rules'] + (int) ($i['suricata_extra_rules'] ?? 0) + (int) ($i['suricata_extra_sets_rules'] ?? 0);
            $p[] = number_format($rules) . ' IDS/IPS rules';
        }
        if (isset($i['clamav_main_signatures']) || isset($i['clamav_daily_signatures'])) {
            $av = (int) ($i['clamav_main_signatures'] ?? 0) + (int) ($i['clamav_daily_signatures'] ?? 0) + (int) ($i['clamav_bytecode_signatures'] ?? 0);
            $p[] = number_format($av) . ' antivirus signatures' . (isset($i['clamav_daily_version']) ? ' (daily ' . $i['clamav_daily_version'] . ')' : '');
        }
        if (($i['signed'] ?? null) === '1') {
            $p[] = 'pack signature included';
        }
        return implode(' · ', $p);
    }
}
