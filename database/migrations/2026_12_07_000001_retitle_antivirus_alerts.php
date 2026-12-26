<?php
// DURG-CMS 3.2.0-rc8: alerts stored before rc7 named the antivirus engine by its package name (ClamAV). The interface
// shows functional names only, as DURG-FW does; the stored titles and advice are rewritten once.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('firewall_alerts')->where('title', 'Antivirus enabled but ClamAV is not running')
            ->update(['title' => 'Antivirus enabled but the antivirus engine is not running']);
        DB::table('firewall_alerts')->where('title', 'like', 'ClamAV signatures % days old')
            ->update(['title' => DB::raw("REPLACE(title, 'ClamAV signatures', 'Antivirus signatures')")]);
        DB::table('firewall_alerts')->where('advice', 'Start ClamAV on the unit; c-icap cannot scan without it.')
            ->update(['advice' => 'Start the antivirus engine on the unit; web content scanning cannot scan without it.']);
    }

    public function down(): void
    {
    }
};
