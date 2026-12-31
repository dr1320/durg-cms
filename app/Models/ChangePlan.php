<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** DURG-CMS 3.3: changes to aliases, rules and NAT that were recorded and not sent yet (PlanRecorder, ChangePlanner) */
class ChangePlan extends Model
{
    public const HOURS = 24;

    protected $fillable = ['title', 'status', 'company_id', 'created_by', 'pushed_by', 'hash', 'expires_at', 'pushed_at'];

    protected $casts = ['expires_at' => 'datetime', 'pushed_at' => 'datetime'];

    /** @return HasMany<ChangePlanTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(ChangePlanTarget::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function pushedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pushed_by');
    }

    /** @param Builder<self> $q */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if (! $user->isGlobalAdmin()) {
            $q->whereNotNull('company_id')->where('company_id', $user->company_id);
        }
    }

    public function expired(): bool
    {
        return $this->status === 'ready' && $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** the exact words to type before a plan for several firewalls is pushed */
    public function phrase(): ?string
    {
        $n = $this->targets->count();

        return $n > 1 ? "PUSH TO {$n} FIREWALLS" : null;
    }
}
