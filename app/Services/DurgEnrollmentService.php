<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Firewall;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * DURG-CMS 2.7.0: reads a DURG-FW enrollment file (format durg-cms-enroll/1, CMS-encrypted to this host's
 * enrollment certificate by "durg-cms-enroll" on the unit) and creates or renews the firewall from it.
 * Same checks as the former sites/enroll-import.sh; the record never leaves the application (no key file).
 *
 * The keypair is made on the host with "durgctl enroll-keygen" and mounted read-only at /etc/durg/enroll.
 * The application can already read every firewall's API key (encrypted with APP_KEY in its database), so
 * letting it decrypt enrollment files adds no new reach.
 */
class DurgEnrollmentService
{
    public const FORMAT = 'durg-cms-enroll/1';

    public function __construct(private string $dir = '/etc/durg/enroll')
    {
    }

    public function keypairAvailable(): bool
    {
        return is_readable($this->dir . '/cms-enroll.key') && is_readable($this->dir . '/cms-enroll.crt');
    }

    /**
     * Decrypt and validate. Returns the record (key => value) plus '_sha256' of the file.
     *
     * @throws RuntimeException with a message for the operator
     */
    public function read(string $bytes, bool $allowPlaintext = false): array
    {
        if ($bytes === '' || strlen($bytes) > 65536) {
            throw new RuntimeException('The file is empty or too large for an enrollment file.');
        }
        $sha = hash('sha256', $bytes);
        if (str_starts_with($bytes, 'format=durg-cms-enroll/')) {
            if (!$allowPlaintext) {
                throw new RuntimeException('This is a plaintext enrollment file (it holds the API secret unencrypted). Only encrypted files are accepted.');
            }
            $plain = $bytes;
        } else {
            $plain = $this->decrypt($bytes);
        }
        $rec = [];
        foreach (preg_split('/\r?\n/', $plain) as $line) {
            if (preg_match('/\A([a-z_0-9]+)=(.*)\z/', $line, $m) && !array_key_exists($m[1], $rec)) {
                $rec[$m[1]] = $m[2];
            }
        }
        $this->validate($rec);
        $rec['_sha256'] = $sha;
        return $rec;
    }

    private function decrypt(string $bytes): string
    {
        if (!$this->keypairAvailable()) {
            throw new RuntimeException('No enrollment keypair on this DURG-CMS host: run "durgctl enroll-keygen" first.');
        }
        $in = tempnam(sys_get_temp_dir(), 'durg-enr-in');
        $out = tempnam(sys_get_temp_dir(), 'durg-enr-out');
        try {
            chmod($in, 0600);
            chmod($out, 0600);
            file_put_contents($in, $bytes);
            $ok = @openssl_cms_decrypt($in, $out, 'file://' . $this->dir . '/cms-enroll.crt',
                'file://' . $this->dir . '/cms-enroll.key', OPENSSL_ENCODING_DER);
            $plain = $ok ? (string) file_get_contents($out) : '';
        } finally {
            @unlink($in);
            if (is_file($out)) {
                file_put_contents($out, str_repeat("\0", (int) @filesize($out)));
                @unlink($out);
            }
        }
        while (openssl_error_string() !== false) {
            // clear the OpenSSL error queue
        }
        if ($plain === '') {
            throw new RuntimeException('Cannot decrypt: not an enrollment file, damaged, or made for another DURG-CMS enrollment certificate.');
        }
        return $plain;
    }

    private function validate(array $r): void
    {
        $g = fn ($k) => (string) ($r[$k] ?? '');
        $err = [];
        if ($g('format') !== self::FORMAT) {
            $err[] = "format '" . $g('format') . "' is not " . self::FORMAT . ' (newer DURG-FW kit? update DURG-CMS)';
        }
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,31}\z/', $g('site_id'))) {
            $err[] = 'site_id is not 1-32 letters, digits, _ or -';
        }
        if (!in_array($g('site_type'), ['closed', 'isolated'], true)) {
            $err[] = 'site_type is not closed or isolated';
        }
        if (!preg_match('/\A[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\z/', $g('hostname'))) {
            $err[] = 'hostname is not a host name label';
        }
        if ($g('product') !== 'DURG-FW') {
            $err[] = 'product is not DURG-FW';
        }
        if (!preg_match('/\A[A-Za-z0-9._+-]+\z/', $g('version'))) {
            $err[] = 'version is not valid';
        }
        $tip = $g('tunnel_ip');
        if (!filter_var($tip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $err[] = 'tunnel_ip is not an IPv4 address';
        } elseif (!preg_match('#\Ahttps://' . preg_quote($tip, '#') . '(:\d{1,5})?\z#', $g('mgmt_url'))) {
            $err[] = 'mgmt_url does not point at tunnel_ip';
        }
        if ($g('wg_pubkey') !== '' && !preg_match('#\A[A-Za-z0-9+/]{43}=\z#', $g('wg_pubkey'))) {
            $err[] = 'wg_pubkey is not a WireGuard public key';
        }
        if ($g('pin_sha256') === '') {
            $err[] = 'no certificate pin in the record (the firewall would be trusted blindly)';
        } elseif (!preg_match('#\A[A-Za-z0-9+/]{43}=\z#', $g('pin_sha256'))) {
            $err[] = 'pin_sha256 is not a base64 SHA-256';
        }
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $g('api_user_expires'))) {
            $err[] = 'api_user_expires is not YYYY-MM-DD';
        }
        if ($g('group_tier') !== '' && !in_array($g('group_tier'), ['manage', 'monitor'], true)) {
            $err[] = 'group_tier is not manage or monitor';
        }
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $g('created'))) {
            $err[] = 'created is not an ISO UTC time';
        }
        foreach (['key' => 'API key', 'secret' => 'API secret'] as $k => $label) {
            if (!preg_match('#\A[A-Za-z0-9+/=._-]{20,}\z#', $g($k))) {
                $err[] = "$label missing or malformed";
            }
        }
        if ($g('enroll_cert_sha256') !== '' && $this->keypairAvailable()) {
            $want = strtolower(str_replace(':', '', $g('enroll_cert_sha256')));
            $have = strtolower((string) openssl_x509_fingerprint((string) file_get_contents($this->dir . '/cms-enroll.crt'), 'sha256'));
            if ($have !== '' && $want !== $have) {
                $err[] = 'enroll_cert_sha256 in the record is not this host\'s enrollment certificate';
            }
        }
        if ($err) {
            throw new RuntimeException('Enrollment file rejected: ' . implode('; ', $err) . '.');
        }
    }

    /**
     * Create the firewall, or renew the one with the same site_id. Returns [Firewall, 'created'|'renewed'|'unchanged'].
     * A connection check with the new key runs first ($check = false only in tests).
     */
    public function apply(array $rec, ?Company $company, ?string $name = null, ?string $address = null,
                          bool $force = false, bool $check = true, bool $moved = false): array
    {
        $existing = Firewall::where('durg_site_id', $rec['site_id'])->first();
        // a firewall added before 2.7.0 (by hand, no enrollment record) with the same address is adopted
        $existing ??= Firewall::whereNull('durg_site_id')->where('url', $rec['mgmt_url'])->first();
        $created = Carbon::parse($rec['created']);
        if ($existing) {
            if ($existing->durg_enroll_sha256 === $rec['_sha256']) {
                return [$existing, 'unchanged'];
            }
            if ($existing->durg_enrolled_at && $created->lt($existing->durg_enrolled_at) && !$force) {
                throw new RuntimeException("This file was created {$rec['created']}, before the one already imported for {$rec['site_id']} ("
                    . $existing->durg_enrolled_at->toIso8601ZuluString() . '): its key was most likely replaced by a renewal.');
            }
            // rc11: a renewal that names another management address is refused unless confirmed. Units with the
            // default host name share the site name "DURG-FW", so a second factory-fresh unit would otherwise
            // silently take over the first unit's record (lab test, 12 Dec 2026).
            if ($existing->url && $existing->url !== $rec['mgmt_url'] && !$moved) {
                throw new RuntimeException("This file renews {$existing->name} (site {$rec['site_id']}) but names another address "
                    . "({$existing->url} -> {$rec['mgmt_url']}). If it is a different firewall, give it its own site name "
                    . '(a distinct host name, or durg-cms-enroll --manifest ... --site) and make a new file. '
                    . 'If this firewall really moved to the new address, confirm it ("the firewall moved", or --moved).');
            }
        } elseif (!$company) {
            throw new RuntimeException('Choose the group this firewall belongs to.');
        }
        $other = Firewall::where('url', $rec['mgmt_url'])->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->first();
        if ($other) {
            throw new RuntimeException("Another firewall ({$other->name}) already uses {$rec['mgmt_url']}.");
        }

        $data = [
            'url' => $rec['mgmt_url'],
            'os_type' => 'durgfw',
            'auth_method' => 'basic',
            'api_key' => $rec['key'],
            'api_secret' => $rec['secret'],
            'tls_public_key_pin' => 'sha256//' . $rec['pin_sha256'],
            'durg_site_id' => $rec['site_id'],
            'durg_site_type' => $rec['site_type'],
            'durg_tier' => $rec['group_tier'] !== '' ? $rec['group_tier'] : 'manage',
            'durg_api_user_expires' => $rec['api_user_expires'],
            'durg_enrolled_at' => $created,
            'durg_enroll_sha256' => $rec['_sha256'],
            'durg_wg_pubkey' => ($rec['wg_pubkey'] ?? '') !== '' ? $rec['wg_pubkey'] : null,
        ];

        if ($check) {
            $probe = new Firewall($data + ['name' => $rec['hostname'], 'company_id' => $company?->id ?? $existing?->company_id]);
            try {
                (new DurgFwApiService($probe))->get('/api/diagnostics/system/system_information');
            } catch (\Throwable $e) {
                throw new RuntimeException('The firewall did not accept the new key (' . $e->getMessage() . '). '
                    . 'Check that DURG-CMS can reach ' . $rec['mgmt_url'] . ' and that the file is the latest one.');
            }
        }

        if ($existing) {
            $existing->fill($data)->save();
            Cache::forget('firewall_static_info_v10_' . $existing->id);
            Log::info('DURG-CMS enrollment renewed', ['site' => $rec['site_id'], 'firewall' => $existing->id, 'tier' => $data['durg_tier']]);
            return [$existing, 'renewed'];
        }
        $fw = Firewall::create($data + [
            'company_id' => $company->id,
            'name' => $name !== null && trim($name) !== '' ? trim($name) : $rec['hostname'],
            'address' => $address !== null && trim($address) !== '' ? trim($address) : null,
            'description' => 'DURG-FW site ' . $rec['site_id'] . ' (' . $rec['site_type'] . '), enrolled ' . $created->format('Y-m-d'),
            'netgate_id' => 'durg-' . $rec['site_id'],
        ]);
        Log::info('DURG-CMS enrollment imported', ['site' => $rec['site_id'], 'firewall' => $fw->id, 'tier' => $data['durg_tier']]);
        return [$fw, 'created'];
    }
}
