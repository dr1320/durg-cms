<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: one step in the life of an alert; written once, never changed */
class FirewallAlertEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['firewall_alert_id', 'event', 'detail', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
