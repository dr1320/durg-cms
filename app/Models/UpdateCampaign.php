<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** DURG-CMS 3.3: one firmware pack for a set of units, installed ring by ring (UpdateCampaigns) */
class UpdateCampaign extends Model
{
    public const RINGS = ['canary', 'pilot', 'production'];

    protected $fillable = ['name', 'update_pack_id', 'status', 'message', 'force', 'window_only', 'created_by'];

    protected $casts = ['force' => 'boolean', 'window_only' => 'boolean'];

    /** @return BelongsTo<UpdatePack, $this> */
    public function pack(): BelongsTo
    {
        return $this->belongsTo(UpdatePack::class, 'update_pack_id');
    }

    /** @return HasMany<UpdateCampaignUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(UpdateCampaignUnit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
