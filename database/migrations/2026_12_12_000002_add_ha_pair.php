<?php
// DURG-CMS 3.2.0-rc12: HA pairs. Two firewalls are linked as primary/secondary; DURG-CMS watches their CARP state
// (alerts: split roles, no master, failover, priority lowered, maintenance), orders firmware pushes (secondary first)
// and warns on the secondary's synchronised pages. Lab test of a DURG-FW 142 HA pair, owner decisions of 12 Dec 2026.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewalls', function (Blueprint $table) {
            $table->unsignedBigInteger('ha_peer_id')->nullable()->index();
            $table->string('ha_role', 10)->nullable();            // primary | secondary
            $table->string('ha_sync_items', 255)->nullable();     // what the primary synchronises (from its HA settings)
        });
        Schema::table('update_pack_pushes', function (Blueprint $table) {
            $table->unsignedBigInteger('wait_for_push_id')->nullable(); // pair order: the primary waits for the secondary
        });
    }

    public function down(): void
    {
        Schema::table('firewalls', function (Blueprint $table) {
            $table->dropColumn(['ha_peer_id', 'ha_role', 'ha_sync_items']);
        });
        Schema::table('update_pack_pushes', function (Blueprint $table) {
            $table->dropColumn('wait_for_push_id');
        });
    }
};
