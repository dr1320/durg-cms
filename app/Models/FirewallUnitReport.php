<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * DURG-CMS 3.2.0-rc10: a Security report made on a unit (manual or scheduled) and collected from its archive.
 * "report" is the exact text the unit fingerprinted; sha256 is that fingerprint (checked when collected).
 */
class FirewallUnitReport extends Model
{
    protected $fillable = ['firewall_id', 'report_id', 'source', 'made_by', 'generated_at', 'period_from', 'period_to', 'sha256', 'report'];

    protected $casts = [
        'generated_at' => 'datetime',
        'period_from' => 'datetime',
        'period_to' => 'datetime',
    ];

    public function firewall()
    {
        return $this->belongsTo(Firewall::class);
    }
}
