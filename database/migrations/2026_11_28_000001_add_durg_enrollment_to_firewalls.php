<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DURG-CMS 2.7.0: the enrollment record of a DURG-FW unit is kept with the firewall (it was spread over
 * sites/*.csv files before), so the application knows the site, the privilege tier and the API user's
 * expiry, and can refuse a replayed or older enrollment file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firewalls', function (Blueprint $table) {
            $table->string('durg_site_id', 32)->nullable()->unique()->after('name');
            $table->string('durg_site_type', 16)->nullable()->after('durg_site_id');
            $table->string('durg_tier', 16)->nullable()->after('durg_site_type');       // manage | monitor
            $table->date('durg_api_user_expires')->nullable()->after('durg_tier');
            $table->timestamp('durg_enrolled_at')->nullable()->after('durg_api_user_expires'); // "created" of the file
            $table->string('durg_enroll_sha256', 64)->nullable()->after('durg_enrolled_at');
            $table->string('durg_wg_pubkey', 64)->nullable()->after('durg_enroll_sha256');
        });
    }

    public function down(): void
    {
        Schema::table('firewalls', function (Blueprint $table) {
            $table->dropUnique(['durg_site_id']);
            $table->dropColumn(['durg_site_id', 'durg_site_type', 'durg_tier', 'durg_api_user_expires',
                'durg_enrolled_at', 'durg_enroll_sha256', 'durg_wg_pubkey']);
        });
    }
};
