<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DURG-CMS 3.3: a VPN connection that must be up; only these raise "VPN down", so dial-in clients do not */
class VpnExpectation extends Model
{
    protected $fillable = ['firewall_id', 'kind', 'peer', 'label', 'minimum'];
}
