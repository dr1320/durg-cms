<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: a decision of a second person about exactly one plan content (hash); used once (TwoPersonRule) */
class Approval extends Model
{
    protected $fillable = ['subject_type', 'subject_id', 'hash', 'decision', 'requested_by', 'decided_by', 'reason', 'expires_at', 'used_at', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime', 'reviewed_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
