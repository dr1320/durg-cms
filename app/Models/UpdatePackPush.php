<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.2: one push of one update pack to one unit, and how far it got. */
class UpdatePackPush extends Model
{
    public const ACTIVE = ['queued', 'uploading', 'installing', 'staged', 'rebooting'];

    protected $fillable = [
        'update_pack_id', 'firewall_id', 'created_by', 'state', 'reboot', 'force', 'upload_id', 'next_chunk', 'sent',
        'message', 'started_at', 'finished_at', 'wait_for_push_id',
    ];

    protected $casts = [
        'reboot' => 'boolean',
        'force' => 'boolean',
        'next_chunk' => 'integer',
        'sent' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /** @return BelongsTo<UpdatePack, $this> */
    public function pack(): BelongsTo
    {
        return $this->belongsTo(UpdatePack::class, 'update_pack_id');
    }

    public function firewall()
    {
        return $this->belongsTo(Firewall::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereIn('state', self::ACTIVE);
    }
}
