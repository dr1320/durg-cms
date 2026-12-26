<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * DURG-CMS 2.9.0: the last security summary of a unit (api/durgcms/status/summary on DURG-FW 4.0.21
 * and later; the IDS API on older units).
 */
class FirewallSummary extends Model
{
    protected $fillable = ['firewall_id', 'source', 'data', 'error', 'collected_at', 'offline_since'];

    protected $casts = [
        'data' => 'array',
        'collected_at' => 'datetime',
        'offline_since' => 'datetime',
    ];

    public function firewall()
    {
        return $this->belongsTo(Firewall::class);
    }
}
