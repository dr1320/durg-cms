<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DURG-CMS 3.3: safe apply of DURG-FW kit 144 (the unit takes an unconfirmed change back), blocks kept by the unit */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('change_plan_targets', function (Blueprint $table) {
            $table->string('safe_id', 32)->nullable();
            $table->timestamp('safe_deadline')->nullable();
            $table->boolean('was_clean')->default(false);      // matched its approved baseline before the push
        });
        Schema::table('firewalls', function (Blueprint $table) {
            $table->boolean('blocks_on_unit')->default(false);  // the blocks were moved from the alias to the unit
        });
    }

    public function down(): void
    {
        Schema::table('change_plan_targets', fn (Blueprint $table) => $table->dropColumn(['safe_id', 'safe_deadline', 'was_clean']));
        Schema::table('firewalls', fn (Blueprint $table) => $table->dropColumn('blocks_on_unit'));
    }
};
