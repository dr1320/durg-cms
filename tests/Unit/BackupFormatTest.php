<?php

namespace Tests\Unit;

use App\Services\SystemBackupService;
use Tests\TestCase;

/* DURG-CMS 3.1: backups are written as DURG3; backups made before 3.1 (ADMX2) still restore */
class BackupFormatTest extends TestCase
{
    private function backupCall(string $m, ...$a)
    {
        $svc = (new \ReflectionClass(SystemBackupService::class))->newInstanceWithoutConstructor();
        $r = new \ReflectionMethod($svc, $m);

        return $r->invoke($svc, ...$a);
    }

    public function test_new_backups_use_the_durg3_format_and_round_trip(): void
    {
        $enc = $this->backupCall('encryptData', 'payload-123', 'Backup-Passw0rd!');
        $this->assertStringStartsWith('DURG3', base64_decode($enc));
        $this->assertSame('payload-123', $this->backupCall('decryptData', $enc, 'Backup-Passw0rd!'));
    }

    public function test_backups_made_before_3_1_still_restore(): void
    {
        $salt = random_bytes(16); $iv = random_bytes(12); $tag = '';
        $key = hash_pbkdf2('sha256', 'Old-Passw0rd!', $salt, 100000, 32, true);
        $ct = openssl_encrypt('old-data', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'admixcentral-backup-v2', 16);
        $this->assertSame('old-data', $this->backupCall('decryptData', base64_encode('ADMX2' . $salt . $iv . $tag . $ct), 'Old-Passw0rd!'));
    }

    public function test_wrong_password_is_refused(): void
    {
        $this->expectException(\Exception::class);
        $this->backupCall('decryptData', $this->backupCall('encryptData', 'x', 'Right-Passw0rd!'), 'Wrong-Passw0rd!');
    }
}
