<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* DURG-CMS 3.2: update packs (signature packs, offline firmware update packs) imported on the DURG-CMS host
   and pushed to the units */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_packs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);                    // signatures | firmware
            $table->string('name', 200);
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size');
            $table->json('info')->nullable();              // PACK-INFO / UPDATE-INFO of the pack
            $table->string('imported_by', 200)->nullable();
            $table->timestamps();
            $table->unique(['kind', 'sha256']);
        });

        Schema::create('update_pack_pushes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('update_pack_id')->constrained()->cascadeOnDelete();
            $table->foreignId('firewall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 20)->default('queued');   // queued, uploading, installing, staged, rebooting, installed, failed
            $table->boolean('reboot')->default(false);          // firmware: reboot as soon as the update is staged
            $table->boolean('force')->default(false);           // firmware: reinstall the same release
            $table->string('upload_id', 32)->nullable();
            $table->unsignedInteger('next_chunk')->default(0);
            $table->unsignedBigInteger('sent')->default(0);
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['firewall_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('update_pack_pushes');
        Schema::dropIfExists('update_packs');
    }
};
