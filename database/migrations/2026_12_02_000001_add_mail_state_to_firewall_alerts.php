<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* DURG-CMS 3.1: alert mails - when an alert was mailed, and when its resolution was mailed */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewall_alerts', function (Blueprint $table) {
            $table->timestamp('mailed_at')->nullable()->after('ack_comment');
            $table->timestamp('resolved_mailed_at')->nullable()->after('mailed_at');
        });
    }

    public function down(): void
    {
        Schema::table('firewall_alerts', function (Blueprint $table) {
            $table->dropColumn(['mailed_at', 'resolved_mailed_at']);
        });
    }
};
