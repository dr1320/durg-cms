<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: a DURG-FW release that was tested with this DURG-CMS (CapabilityMatrix) */
class TestedRelease extends Model
{
    protected $fillable = ['release', 'approved_by', 'note'];

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
