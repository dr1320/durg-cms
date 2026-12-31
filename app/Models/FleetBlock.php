<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** DURG-CMS 3.3: one address blocked on all units of a group or the fleet (FleetBlocker) */
class FleetBlock extends Model
{
    protected $fillable = ['ip', 'hours', 'reason', 'company_id', 'created_by', 'expires_at', 'removed_at'];

    protected $casts = ['hours' => 'integer', 'expires_at' => 'datetime', 'removed_at' => 'datetime'];

    /** @return HasMany<FirewallIpBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(FirewallIpBlock::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param Builder<self> $q */
    public function scopeManagedBy(Builder $q, User $user): void
    {
        if (! $user->isGlobalAdmin()) {
            $q->whereNotNull('company_id')->where('company_id', $user->company_id);
        }
    }

    public function ended(): bool
    {
        return $this->removed_at !== null || $this->expires_at->isPast();
    }
}
