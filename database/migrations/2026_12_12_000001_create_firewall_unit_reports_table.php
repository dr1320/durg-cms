<?php
// DURG-CMS 3.2.0-rc10: Security reports made on the units (DURG-FW 4.0.42: manual and scheduled, archived on the unit
// with their SHA-256 fingerprint) and collected here; only reports whose text matches their fingerprint are kept.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firewall_unit_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->string('report_id', 40);
            $table->string('source', 16);
            $table->string('made_by', 120)->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('period_from')->nullable();
            $table->timestamp('period_to')->nullable();
            $table->char('sha256', 64);
            $table->longText('report');
            $table->timestamps();
            $table->unique(['firewall_id', 'report_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_unit_reports');
    }
};
