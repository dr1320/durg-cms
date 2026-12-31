<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: exposure score of one unit and the known vulnerabilities of its packages */
class UnitExposure extends Model
{
    protected $fillable = ['firewall_id', 'score', 'weights', 'findings', 'config_snapshot_id', 'scored_at', 'packages', 'packages_at', 'vulnerabilities', 'intel'];

    protected $casts = ['score' => 'integer', 'weights' => 'integer', 'findings' => 'array', 'packages' => 'array', 'vulnerabilities' => 'array', 'scored_at' => 'datetime', 'packages_at' => 'datetime'];

    /** @return BelongsTo<Firewall, $this> */
    public function firewall(): BelongsTo
    {
        return $this->belongsTo(Firewall::class);
    }
}
