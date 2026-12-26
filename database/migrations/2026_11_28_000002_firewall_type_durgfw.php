<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * DURG-CMS 2.8.0: DURG-FW is the only firewall type. The stored type is "durgfw" (it was "opnsense");
 * SSH backup and token authentication (the generic API only) are cleared.
 */
return new class extends Migration
{
    public function up(): void
    {
        $other = DB::table('firewalls')->whereNotIn('os_type', ['opnsense', 'durgfw'])->count();
        if ($other > 0) {
            Log::warning("DURG-CMS 2.8.0: {$other} firewall(s) of another type are now handled as DURG-FW (check or delete them)");
        }
        DB::table('firewalls')->update([
            'os_type' => 'durgfw', 'auth_method' => 'basic', 'api_token' => null,
            'ssh_username' => null, 'ssh_password' => null, 'ssh_host_key_fingerprint' => null, 'ssh_port' => null,
        ]);
        Schema::table('firewalls', function (Blueprint $table) {
            $table->string('os_type')->default('durgfw')->change();
        });
    }

    public function down(): void
    {
        DB::table('firewalls')->where('os_type', 'durgfw')->update(['os_type' => 'opnsense']);
        Schema::table('firewalls', function (Blueprint $table) {
            $table->string('os_type')->default('pfsense')->change();
        });
    }
};
