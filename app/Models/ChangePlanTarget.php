<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: one firewall of a change plan */
class ChangePlanTarget extends Model
{
    protected $fillable = ['change_plan_id', 'firewall_id', 'status', 'operations', 'changes', 'refusals', 'warnings', 'base_hash', 'message',
        'snapshot_before', 'snapshot_after', 'rollback', 'safe_id', 'safe_deadline', 'was_clean'];

    protected $casts = ['operations' => 'encrypted:array', 'changes' => 'encrypted:array', 'refusals' => 'array', 'warnings' => 'array',
        'safe_deadline' => 'datetime', 'was_clean' => 'boolean'];

    /** @return BelongsTo<ChangePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ChangePlan::class, 'change_plan_id');
    }

    /** @return BelongsTo<Firewall, $this> */
    public function firewall(): BelongsTo
    {
        return $this->belongsTo(Firewall::class);
    }
}
