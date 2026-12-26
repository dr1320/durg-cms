<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * DURG-CMS 2.9.0: one problem on one unit, kept while the rule that found it keeps matching.
 */
class FirewallAlert extends Model
{
    public const SEVERITIES = ['critical' => 0, 'high' => 1, 'warning' => 2];

    protected $fillable = [
        'firewall_id', 'rule_key', 'severity', 'category', 'title', 'detail', 'evidence', 'advice', 'count',
        'first_seen_at', 'last_seen_at', 'resolved_at', 'acknowledged_at', 'acknowledged_by', 'ack_comment',
        'mailed_at', 'resolved_mailed_at',
    ];

    protected $casts = [
        'evidence' => 'array',
        'count' => 'integer',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'resolved_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'mailed_at' => 'datetime',
        'resolved_mailed_at' => 'datetime',
    ];

    public function firewall()
    {
        return $this->belongsTo(Firewall::class);
    }

    public function acknowledgedBy()
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('resolved_at');
    }

    /** alerts of the firewalls this user may see (global admins: all) */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->isGlobalAdmin()) {
            return $q;
        }
        return $q->whereHas('firewall', fn (Builder $f) => $f->where('company_id', $user->company_id));
    }
}
