<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DURG-CMS 3.0.0: one row per unit and day for the reports (week, month): the 24-hour figures of the last
 * security summary of that day, the day's top lists, and the minutes the unit was unreachable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('ids_total')->default(0);
            $table->unsignedInteger('ids_high')->default(0);
            $table->unsignedInteger('ids_blocked')->default(0);
            $table->unsignedInteger('apps_total')->default(0);
            $table->unsignedInteger('apps_blocked')->default(0);
            $table->unsignedInteger('av_detections')->default(0);
            $table->unsignedInteger('failed_logins')->default(0);
            $table->unsignedInteger('ai_pending')->default(0);
            $table->unsignedInteger('offline_minutes')->default(0);
            $table->unsignedInteger('samples')->default(0);
            $table->json('top')->nullable();               // signatures, sources, apps, av (top 5 each)
            $table->timestamps();
            $table->unique(['firewall_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_daily_stats');
    }
};
