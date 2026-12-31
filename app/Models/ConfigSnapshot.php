<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: one version of a unit's configuration; the XML itself is an encrypted file (ConfigSnapshotStore) */
class ConfigSnapshot extends Model
{
    protected $fillable = ['firewall_id', 'path', 'sha256_hash', 'size_bytes', 'reason', 'taken_at', 'last_seen_at'];

    protected $hidden = ['path'];

    protected $casts = ['taken_at' => 'datetime', 'last_seen_at' => 'datetime'];

    /** @return BelongsTo<Firewall, $this> */
    public function firewall(): BelongsTo
    {
        return $this->belongsTo(Firewall::class);
    }
}
