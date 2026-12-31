<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DURG-CMS 3.3: change plans (view, approve, push) and two-person approvals */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_plans', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('status', 20)->default('preparing');   // preparing, ready, refused, pushing, done, partly, failed, cancelled
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();   // empty: units of several groups
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pushed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hash', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('change_plan_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('preparing');   // preparing, ready, refused, queued, pushing, done, check, failed, stale, rolled_back
            $table->longText('operations');                       // encrypted
            $table->longText('changes')->nullable();              // encrypted
            $table->json('refusals')->nullable();
            $table->json('warnings')->nullable();
            $table->string('base_hash', 64)->nullable();
            $table->string('message', 1000)->nullable();
            $table->foreignId('snapshot_before')->nullable()->constrained('config_snapshots')->nullOnDelete();
            $table->foreignId('snapshot_after')->nullable()->constrained('config_snapshots')->nullOnDelete();
            $table->string('rollback', 20)->default('none');      // none, unit (the unit restores by itself without a confirmation)
            $table->timestamps();
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 40);                   // plan, update
            $table->unsignedBigInteger('subject_id');
            $table->string('hash', 64);
            $table->string('decision', 12);                       // approved, rejected, override
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();   // overrides are reviewed afterwards
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('change_plan_targets');
        Schema::dropIfExists('change_plans');
    }
};
