<?php

namespace App\Services;

use App\Models\Firewall;

/**
 * The API client for a DURG-FW (the status surface: refreshSystemStatus(), setApiTimeout()).
 */
class FirewallApiFactory
{
    public static function make(Firewall $firewall): DurgFwApiService
    {
        return new DurgFwApiService($firewall);
    }
}
