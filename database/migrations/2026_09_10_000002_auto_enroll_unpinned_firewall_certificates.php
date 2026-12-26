<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    /**
     * Automatically discover and enroll public key pins for existing firewalls
     * using native self-signed certificates, preventing connection failures on update.
     */
    public function up(): void
    {
        // DURG-CMS 3.1: no trust-on-first-use. This upstream migration pinned whatever certificate an
        // unpinned firewall presented; pins now come only from the enrollment file. Kept as a no-op so the
        // migration history of existing installations stays unchanged.
    }

    public function down(): void
    {
        // No-op: preserve enrolled pins
    }
};
