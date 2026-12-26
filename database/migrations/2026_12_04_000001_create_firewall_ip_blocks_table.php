<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* DURG-CMS 3.2: time-limited IP blocks made from an alert (one row per block on one unit) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_ip_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_id')->nullable()->constrained('firewall_alerts')->nullOnDelete();
            $table->string('ip', 45);
            $table->unsignedSmallInteger('hours');
            $table->string('comment', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('removed_reason', 20)->nullable();   // expired | manual
            $table->string('last_error', 500)->nullable();        // a failed removal is retried
            $table->timestamps();
            $table->index(['firewall_id', 'ip', 'removed_at']);
            $table->index(['removed_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_ip_blocks');
    }
};
