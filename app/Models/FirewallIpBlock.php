<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * DURG-CMS 3.2: a time-limited block of one source address on one unit, made from an alert.
 * Active while removed_at is null; DURG-CMS removes it from the unit when expires_at has passed.
 */
class FirewallIpBlock extends Model
{
    protected $fillable = [
        'firewall_id', 'alert_id', 'ip', 'hours', 'comment', 'created_by', 'expires_at',
        'removed_at', 'removed_by', 'removed_reason', 'last_error',
    ];

    protected $casts = [
        'hours' => 'integer',
        'expires_at' => 'datetime',
        'removed_at' => 'datetime',
    ];

    public function firewall()
    {
        return $this->belongsTo(Firewall::class);
    }

    public function alert()
    {
        return $this->belongsTo(FirewallAlert::class, 'alert_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('removed_at');
    }
}
