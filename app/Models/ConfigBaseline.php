<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: a configuration approved by an administrator; the newest one of a unit is in force, older ones are its history */
class ConfigBaseline extends Model
{
    protected $fillable = ['firewall_id', 'config_snapshot_id', 'approved_by', 'note'];

    /** @return BelongsTo<ConfigSnapshot, $this> */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ConfigSnapshot::class, 'config_snapshot_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
