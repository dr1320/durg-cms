<?php

namespace Tests\Unit;

use App\Services\DurgMail;
use Tests\TestCase;

/* DURG-CMS 3.1: mail only with TLS and a verified server certificate */
class DurgMailTransportTest extends TestCase
{
    public function test_security_modes_and_default_ports(): void
    {
        $this->assertSame(['tls' => 465, 'starttls' => 587, 'none' => 25], DurgMail::ENCRYPTION);
        $t = DurgMail::transport(['smtp_host' => 'relay.example.org', 'smtp_encryption' => 'tls']);
        $this->assertSame(465, $t->getStream()->getPort());
    }

    public function test_plain_smtp_for_an_internal_relay(): void
    {
        $t = DurgMail::transport(['smtp_host' => 'relay.example.org', 'smtp_port' => 2525, 'smtp_encryption' => 'none']);
        $this->assertFalse($t->getStream()->isTLS());
        $this->assertSame(2525, $t->getStream()->getPort());
        $this->assertFalse((new \ReflectionProperty($t, 'autoTls'))->getValue($t));
        $this->assertFalse((new \ReflectionProperty($t, 'requireTls'))->getValue($t));
    }

    public function test_unknown_mode_falls_back_to_starttls_required(): void
    {
        $t = DurgMail::transport(['smtp_host' => 'relay.example.org', 'smtp_encryption' => 'bogus']);
        $this->assertTrue((new \ReflectionProperty($t, 'requireTls'))->getValue($t));
        $this->assertSame(587, $t->getStream()->getPort());
    }

    public function test_implicit_tls_verifies_the_certificate(): void
    {
        $t = DurgMail::transport(['smtp_host' => 'mail.example.gov.in', 'smtp_port' => 465, 'smtp_encryption' => 'tls',
            'smtp_username' => 'u', 'smtp_password' => 'p']);
        $o = $t->getStream()->getStreamOptions()['ssl'];
        $this->assertTrue($o['verify_peer'] && $o['verify_peer_name']);
        $this->assertFalse($o['allow_self_signed']);
        $this->assertTrue($t->getStream()->isTLS());
        $this->assertSame(465, $t->getStream()->getPort());
    }

    public function test_starttls_is_required(): void
    {
        $t = DurgMail::transport(['smtp_host' => 'mail.example.org', 'smtp_port' => 587, 'smtp_encryption' => 'starttls']);
        $this->assertFalse($t->getStream()->isTLS());
        $r = new \ReflectionProperty($t, 'requireTls');
        $this->assertTrue($r->getValue($t));
    }

    public function test_own_ca_is_used_and_bad_pem_ignored(): void
    {
        $this->assertNull(DurgMail::caFile('not a certificate'));
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'Lab CA'], $key);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, 30), $pem);
        $t = DurgMail::transport(['smtp_host' => 'mail.example.org', 'smtp_encryption' => 'tls', 'smtp_ca_pem' => $pem]);
        $this->assertFileExists($t->getStream()->getStreamOptions()['ssl']['cafile']);
    }
}
