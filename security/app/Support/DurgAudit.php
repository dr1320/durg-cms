<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Audit trail, the counterpart of DURG-FW's auditd (AUDITD=1) and TLS syslog:
 * one JSON line per sign-in event and per change (POST/PUT/PATCH/DELETE), in
 * storage/logs/audit-YYYY-MM-DD.log (kept DURG_AUDIT_DAYS days). With
 * DURG_AUDIT_STDERR=1 the lines also go to the container log, which
 * "durgctl syslog" forwards to a TLS syslog collector.
 * Never logged: request bodies, passwords, API keys or secrets.
 */
class DurgAudit
{
    public static function log(string $event, array $data = []): void
    {
        if (!config('durg-security.audit.enabled', true)) {
            return;
        }
        $req = request();
        $user = auth()->user();
        $line = array_merge([
            'ts'    => gmdate('Y-m-d\TH:i:s\Z'),
            'event' => $event,
            'ip'    => $req?->ip(),
            'user'  => $user?->email,
            'uid'   => $user?->getKey(),
            'role'  => $user?->role,
        ], $data);
        try {
            Log::channel('durg_audit')->info($event, $line);
        } catch (\Throwable $e) {
            // auditing must never break a request
            error_log('[durg-audit] ' . json_encode($line));
        }
    }
}
