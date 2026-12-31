<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DURG-CMS 3.3: history of an alert, maintenance windows, VPN peers that must be up */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_alert_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20);       // opened, reopened, severity, acknowledged, unacknowledged, mailed, held, resolved
            $table->string('detail', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['firewall_alert_id', 'id']);
        });

        Schema::create('maintenance_windows', function (Blueprint $table) {
            $table->id();
            // both empty: the whole fleet
            $table->foreignId('firewall_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('vpn_expectations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);         // wireguard, ipsec
            $table->string('peer', 100);        // wireguard: tunnel|peer; ipsec: "established"
            $table->string('label', 100);
            $table->unsignedSmallInteger('minimum')->default(1);
            $table->timestamps();
            $table->unique(['firewall_id', 'kind', 'peer']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vpn_expectations');
        Schema::dropIfExists('maintenance_windows');
        Schema::dropIfExists('firewall_alert_events');
    }
};
