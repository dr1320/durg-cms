<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DURG-CMS 3.0.0: daily figures of one unit (reports). */
class FirewallDailyStat extends Model
{
    protected $fillable = ['firewall_id', 'day', 'ids_total', 'ids_high', 'ids_blocked', 'apps_total', 'apps_blocked',
        'av_detections', 'failed_logins', 'ai_pending', 'offline_minutes', 'samples', 'top'];

    protected $casts = ['day' => 'date', 'top' => 'array'];

    public function firewall()
    {
        return $this->belongsTo(Firewall::class);
    }
}
