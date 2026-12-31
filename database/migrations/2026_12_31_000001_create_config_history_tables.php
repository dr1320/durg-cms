<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DURG-CMS 3.3: configuration history (encrypted), approved baselines, drift, and the capability evidence of a unit */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->string('path');                        // encrypted file on the local disk
            $table->string('sha256_hash', 64);             // of the plain XML
            $table->unsignedBigInteger('size_bytes');
            $table->string('reason', 20);                  // scheduled, manual, imported
            $table->timestamp('taken_at');
            $table->timestamp('last_seen_at');             // a later backup was identical
            $table->timestamps();
            $table->index(['firewall_id', 'taken_at']);
        });

        Schema::create('config_baselines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('config_snapshot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500);
            $table->timestamps();
        });

        Schema::create('config_drifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('config_baseline_id')->constrained()->cascadeOnDelete();
            $table->foreignId('config_snapshot_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('changes');
            $table->json('sections');                      // section => number of changes; no values
            $table->timestamp('checked_at');
            $table->timestamps();
        });

        Schema::create('tested_releases', function (Blueprint $table) {
            $table->id();
            $table->string('release', 60)->unique();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500);
            $table->timestamps();
        });

        Schema::table('firewalls', function (Blueprint $table) {
            $table->boolean('is_lab')->default(false);
            $table->string('platform_release', 60)->nullable();
            $table->timestamp('platform_verified_at')->nullable();
            $table->string('platform_conflict', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('firewalls', function (Blueprint $table) {
            $table->dropColumn(['is_lab', 'platform_release', 'platform_verified_at', 'platform_conflict']);
        });
        Schema::dropIfExists('tested_releases');
        Schema::dropIfExists('config_drifts');
        Schema::dropIfExists('config_baselines');
        Schema::dropIfExists('config_snapshots');
    }
};
