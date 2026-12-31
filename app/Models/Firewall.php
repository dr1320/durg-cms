<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Firewall extends Model
{
    use HasFactory;
    protected $fillable = [
        'company_id',
        'name',
        'os_type',
        'url',
        'tls_public_key_pin',
        'auth_method',
        'api_key',
        'api_secret',
        'api_token',
        'description',
        'is_dirty',
        'blocks_on_unit',
        'netgate_id',
        'address',
        'latitude',
        'longitude',
        'ssh_port',
        'ssh_host_key_fingerprint',
        'ssh_username',
        'ssh_password',
        // DURG-CMS 2.7.0: enrollment record (DurgEnrollmentService)
        'durg_site_id',
        'durg_site_type',
        'durg_tier',
        'durg_api_user_expires',
        'durg_enrolled_at',
        'durg_enroll_sha256',
        'durg_wg_pubkey',
        // DURG-CMS 3.2.0-rc12: HA pair (DurgHaPair)
        'ha_peer_id',
        'ha_role',
        'ha_sync_items',
    ];

    /**
     * Prevent credential leakage in JSON serialization (toArray, toJson, API responses, logs).
     * Use makeVisible() explicitly when credentials are needed (e.g., backup export).
     */
    protected $hidden = [
        'api_key',
        'api_secret',
        'api_token',
        'ssh_password',
        'ssh_username',
    ];

    protected $casts = [
        'api_key' => 'encrypted',
        'api_secret' => 'encrypted',
        'api_token' => 'encrypted',
        'ssh_password' => 'encrypted',
        'is_dirty' => 'boolean',
        'blocks_on_unit' => 'boolean',
        'durg_api_user_expires' => 'date',
        'durg_enrolled_at' => 'datetime',
        'is_lab' => 'boolean',
        'platform_verified_at' => 'datetime',
    ];

    public function getRouteKeyName()
    {
        return 'id';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        // Accept both numeric id and netgate_id for backwards compatibility
        return $this->where('id', $value)
            ->orWhere('netgate_id', $value)
            ->first() ?? abort(404);
    }

    /** DURG-CMS 2.7.0: a monitor-tier unit gives DURG-CMS read access only (writes get HTTP 403). */
    public function isMonitorTier(): bool
    {
        return $this->durg_tier === 'monitor';
    }

    /** DURG-CMS 2.8.0: DURG-FW is the only firewall type (os_type durgfw). */
    public function isDurgFw(): bool
    {
        return true;
    }

    public function getOsDisplayNameAttribute(): string
    {
        return 'DURG-FW';
    }

    public function durgFwApi(): \App\Services\DurgFwApiService
    {
        return new \App\Services\DurgFwApiService($this);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Company, $this> */
    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Get all device connections for this firewall.
     */
    public function deviceConnections()
    {
        return $this->hasMany(DeviceConnection::class);
    }

    /**
     * Get the most recent active connection for this firewall.
     */
    public function activeConnection()
    {
        return $this->hasOne(DeviceConnection::class)
            ->whereNull('disconnected_at')
            ->latest('connected_at');
    }

    /**
     * Check if this firewall has an active WebSocket connection.
     */
    public function isConnectedViaWebSocket(): bool
    {
        return $this->activeConnection()->exists();
    }

    /**
     * Get the config backup for this firewall.
     */
    /** rc12: the other firewall of this unit's HA pair */
    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Firewall, $this> */
    public function haPeer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Firewall::class, 'ha_peer_id');
    }

    /** rc12: the primary of this unit's HA pair (itself when it is the primary), or null */
    public function haPrimary(): ?Firewall
    {
        if (!$this->ha_peer_id) {
            return null;
        }
        return $this->ha_role === 'primary' ? $this : $this->haPeer;
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<FirewallConfigBackup, $this> */
    public function configBackup(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(FirewallConfigBackup::class);
    }

    /**
     * DURG-CMS 3.3: last comparison with the approved baseline
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<ConfigDrift, $this>
     */
    public function configDrift(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ConfigDrift::class);
    }

    /** 3.3: a function the unit itself names in its last summary (DURG-FW kit 144+) */
    public function offers(string $feature): bool
    {
        return $this->securitySummary?->source === 'summary' && in_array($feature, (array) ($this->securitySummary->data['features'] ?? []), true);
    }

    /**
     * DURG-CMS 2.9.0: last security summary (dashboard)
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<FirewallSummary, $this>
     */
    public function securitySummary(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(FirewallSummary::class);
    }

    /** DURG-CMS 2.9.0: alerts found on this unit */
    public function alerts()
    {
        return $this->hasMany(FirewallAlert::class);
    }
}
