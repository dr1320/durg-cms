<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DURG-CMS 3.3: exposure score, known vulnerabilities of the installed packages, blocks for a group or the fleet */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_exposures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->nullable();        // 0 (nothing found) to 100
            $table->unsignedSmallInteger('weights')->nullable();     // version of the rules that gave the score
            $table->json('findings')->nullable();
            $table->foreignId('config_snapshot_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('scored_at')->nullable();
            $table->json('packages')->nullable();                    // name => version
            $table->timestamp('packages_at')->nullable();
            $table->json('vulnerabilities')->nullable();
            $table->string('intel', 64)->nullable();                 // SHA-256 of the vulnerability pack used
            $table->timestamps();
        });

        Schema::create('fleet_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45);
            $table->unsignedSmallInteger('hours');
            $table->string('reason', 500);
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();     // empty: the whole fleet
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('firewall_ip_blocks', function (Blueprint $table) {
            $table->foreignId('fleet_block_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('firewall_ip_blocks', fn (Blueprint $table) => $table->dropConstrainedForeignId('fleet_block_id'));
        Schema::dropIfExists('fleet_blocks');
        Schema::dropIfExists('unit_exposures');
    }
};
