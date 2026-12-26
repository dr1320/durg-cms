<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DURG-CMS 2.9.0: the fleet dashboard.
 *
 * firewall_summaries  the last security summary of each unit (IDS/IPS, antivirus, signature ages,
 *                     integrity, failed logins, certificate, disk), collected every 5 minutes, and
 *                     since when the unit is unreachable;
 * firewall_alerts     one row per problem and unit: opened when a rule matches, updated while it
 *                     keeps matching, resolved when it no longer does; acknowledged by a person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source', 16)->default('none');      // summary | ids-api | none
            $table->json('data')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('offline_since')->nullable();
            $table->timestamps();
        });

        Schema::create('firewall_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->string('rule_key', 120);                   // e.g. integrity, offline, ids_src:10.0.0.5
            $table->string('severity', 10);                    // critical | high | warning
            $table->string('category', 20);                    // availability | ids | av | integrity | access | lifecycle | health
            $table->string('title', 200);
            $table->string('detail', 500)->nullable();
            $table->json('evidence')->nullable();
            $table->string('advice', 500)->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ack_comment', 500)->nullable();
            $table->timestamps();
            $table->index(['firewall_id', 'rule_key']);
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_alerts');
        Schema::dropIfExists('firewall_summaries');
    }
};
