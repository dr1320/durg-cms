<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DURG-CMS 3.3: firmware updates in rings (canary, pilot, production) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('update_pack_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('open');       // open, stopped, done, cancelled
            $table->string('message', 500)->nullable();
            $table->boolean('force')->default(false);            // reinstall the same release
            $table->boolean('window_only')->default(true);       // production only inside a maintenance window
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('update_campaign_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('update_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->string('ring', 12);                          // canary, pilot, production
            $table->foreignId('update_pack_push_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['update_campaign_id', 'firewall_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('update_campaign_units');
        Schema::dropIfExists('update_campaigns');
    }
};
