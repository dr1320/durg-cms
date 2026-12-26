<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'company_id',
        'role',
        'last_login_at',
        'theme_preference',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function isAdmin()
    {
        return $this->role === 'admin';
    }

    public function isGlobalAdmin()
    {
        return $this->role === 'admin' && is_null($this->company_id);
    }

    public function isCompanyAdmin()
    {
        return $this->role === 'admin' && !is_null($this->company_id);
    }

    public function isUser()
    {
        return $this->role === 'user';
    }

    public function isReadOnly()
    {
        if ($this->role === 'readonly') {
            return true;
        }
        // DURG-CMS 2.7.0: on the pages of a monitor-tier DURG-FW (firewall/{firewall}/...) everybody is
        // read-only - the unit refuses changes from that API key anyway (HTTP 403). The firewall's own
        // DURG-CMS record (firewalls/{firewall}/edit: name, address) stays editable.
        $req = request();
        if ($req && $req->is('firewall/*')) {
            $fw = $req->route('firewall');
            if (is_string($fw) || is_int($fw)) {
                $fw = \App\Models\Firewall::find($fw);
            }
            if ($fw instanceof \App\Models\Firewall && $fw->isMonitorTier()) {
                return true;
            }
        }
        return false;
    }

    /** True when the user is read-only only because the current firewall is monitor tier. */
    public function isMonitorTierContext(): bool
    {
        return $this->role !== 'readonly' && $this->isReadOnly();
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'password'          => 'hashed',
        ];
    }
}
