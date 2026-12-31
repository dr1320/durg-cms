<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DURG-CMS 3.3: result of the last comparison of a unit with its baseline: counts only, the values stay in the encrypted files */
class ConfigDrift extends Model
{
    protected $fillable = ['firewall_id', 'config_baseline_id', 'config_snapshot_id', 'changes', 'sections', 'checked_at'];

    protected $casts = ['sections' => 'array', 'checked_at' => 'datetime'];
}
