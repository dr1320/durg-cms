<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DURG-CMS 3.3: planned work on one unit, a group or the fleet. Alert mails are held while it lasts; polling, alerts
 * and pages go on. What is still open afterwards is mailed then.
 */
class MaintenanceWindow extends Model
{
    public const MAX_HOURS = 168;

    protected $fillable = ['firewall_id', 'company_id', 'starts_at', 'ends_at', 'reason', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    /** @return BelongsTo<Firewall, $this> */
    public function firewall(): BelongsTo
    {
        return $this->belongsTo(Firewall::class);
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
    public function scopeActive(Builder $q, $now = null): void
    {
        $now ??= now();
        $q->where('starts_at', '<=', $now)->where('ends_at', '>', $now);
    }

    /** windows an administrator of one group may see and end: those of the group and its units */
    public function scopeManagedBy(Builder $q, User $user): void
    {
        if (! $user->isGlobalAdmin()) {
            $q->where(fn ($w) => $w->where('company_id', $user->company_id)
                ->orWhereIn('firewall_id', Firewall::where('company_id', $user->company_id)->select('id')));
        }
    }

    /** the active window of a unit that ends last */
    public static function of(Firewall $fw, $now = null): ?self
    {
        return self::active($now)->where(fn ($w) => $w->where('firewall_id', $fw->id)->orWhere('company_id', $fw->company_id)
            ->orWhere(fn ($a) => $a->whereNull('firewall_id')->whereNull('company_id')))->orderByDesc('ends_at')->first();
    }

    /** @return list<int> units with an active window */
    public static function heldUnits($now = null): array
    {
        $w = self::active($now)->get();
        if ($w->isEmpty()) {
            return [];
        }
        $q = Firewall::query();
        if (! $w->contains(fn ($x) => $x->firewall_id === null && $x->company_id === null)) {
            $q->whereIn('id', $w->pluck('firewall_id')->filter())->orWhereIn('company_id', $w->pluck('company_id')->filter());
        }

        return $q->pluck('id')->all();
    }

    public function target(): string
    {
        return $this->firewall_id ? ($this->firewall->name ?? '?') : ($this->company_id ? 'Group '.($this->company->name ?? '?') : 'Whole fleet');
    }
}
