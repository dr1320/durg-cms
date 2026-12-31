<?php

namespace Tests\Unit;

use App\Services\ConfigNormalizer;
use App\Services\ConfigSemanticDiff;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/* DURG-CMS 3.3: what counts as a difference between two DURG-FW configurations, and what never leaves the normaliser */
class ConfigSemanticDiffTest extends TestCase
{
    private function xml(): string
    {
        return file_get_contents(base_path('tests/Fixtures/durgfw-config.xml'));
    }

    private function diff(string $a, string $b): array
    {
        $n = new ConfigNormalizer;

        return (new ConfigSemanticDiff)->compare($n->normalize($a), $n->normalize($b));
    }

    private function replace(string $from, string $to, ?string $xml = null): string
    {
        $xml ??= $this->xml();
        $this->assertSame(1, substr_count($xml, $from), $from);

        return str_replace($from, $to, $xml);
    }

    public function test_a_saved_but_unchanged_configuration_has_no_difference(): void
    {
        $x = $this->xml();
        $y = $this->replace('<time>1700000000.0</time>', '<time>1800000000.0</time>');
        $y = $this->replace('/ui/x made changes', '/ui/y made changes', $y);
        $y = $this->replace('<time>2.0</time>', '<time>9.0</time>', $y);
        $y = $this->replace('<pwd_changed_at>1.0</pwd_changed_at><dashboard>{"a":1}</dashboard>', '<dashboard>{"b":2}</dashboard>', $y);
        $y = str_replace('persisted_at="1.00"', 'persisted_at="2.00"', $y);
        // a model writes fields it did not write before, empty or 0
        $y = $this->replace('<log>0</log>', '<nosync>0</nosync><statetimeout/>', $y);
        $y = $this->replace('"time":"1.0"', '"time":"2.0"', $y);
        // other order of the elements
        $y = $this->replace('<if>igb1</if><tag>10</tag>', '<tag>10</tag><if>igb1</if>', $y);
        // an entry receives its uuid
        $this->assertSame([], $this->diff(str_replace(' uuid="40000000-0000-4000-8000-000000000002"', '', $x), $y));
        $this->assertSame([], $this->diff(preg_replace('/>\s+</', '><', $x), $y));
    }

    public static function entries(): array
    {
        return [
            'user' => ['Users & groups', '#<user .*?</user>#', '<name>root</name>', '<name>toor</name>'],
            'group' => ['Users & groups', '#<group .*?</group>#', '<priv>page-all</priv>', '<priv>page-all</priv><priv>page-x</priv>'],
            'interface' => ['Interfaces', '#<lan>.*?</lan>#', '<descr>Office</descr>', '<descr>Guests</descr>'],
            'vlan' => ['Interfaces', '#<vlan .*?</vlan>#', '<tag>10</tag>', '<tag>11</tag>'],
            'virtual ip' => ['HA & virtual IPs', '#<vip .*?</vip>#', '<vhid>5</vhid>', '<vhid>6</vhid>'],
            'route' => ['Routes', '#<route .*?</route>#', '203.0.113.0/24', '203.0.113.0/25'],
            'port forward' => ['NAT', '#<rule uuid="20.*?</rule>#', '<local-port>443</local-port>', '<local-port>8443</local-port>'],
            'certificate' => ['Certificates', '#<ca .*?</ca>#', 'Site CA', 'Other CA'],
            'alias' => ['Aliases', '#<alias .*?</alias>#s', "\n198.51.100.11", "\n198.51.100.12"],
            'rule' => ['Firewall rules', '#<rule uuid="40.*?</rule>#', '<action>pass</action>', '<action>block</action>'],
            'older rule' => ['Firewall rules', '#<rule><type>block.*?</rule>#', '<type>block</type>', '<type>reject</type>'],
            'gateway' => ['Gateways', '#<gateway_item .*?</gateway_item>#', '<gateway>192.0.2.1</gateway>', '<gateway>192.0.2.3</gateway>'],
            'wireguard' => ['VPN', '#<server uuid.*?</server>#', '<port>51820</port>', '<port>51821</port>'],
            'ipsec' => ['VPN', '#<Connection uuid.*?</Connection>#', '203.0.113.9', '203.0.113.10'],
            'openvpn' => ['VPN', '#<Instance uuid.*?</Instance>#', '<port>1194</port>', '<port>1195</port>'],
            'syslog' => ['Logging', '#<destination uuid.*?</destination>#', '192.0.2.50', '192.0.2.51'],
        ];
    }

    #[DataProvider('entries')]
    public function test_every_section_reports_added_removed_and_changed_entries(string $section, string $entry, string $from, string $to): void
    {
        $with = $this->xml();
        $without = preg_replace($entry, '', $with, 1, $n);
        $this->assertSame(1, $n);

        $added = $this->diff($without, $with);
        $this->assertSame([[$section, 'added']], array_map(fn ($c) => [$c['section'], $c['type']], $added));
        $removed = $this->diff($with, $without);
        $this->assertSame([[$section, 'removed']], array_map(fn ($c) => [$c['section'], $c['type']], $removed));
        $changed = $this->diff($with, $this->replace($from, $to));
        if ($section === 'Firewall rules' && str_contains($from, 'type')) {
            // an entry without id and name: the old one is gone, a new one is there
            $this->assertSame(['added', 'removed'], array_column($changed, 'type'));
        } else {
            $this->assertSame([[$section, 'changed']], array_map(fn ($c) => [$c['section'], $c['type']], $changed));
            $this->assertCount(1, $changed[0]['fields']);
        }
    }

    public function test_settings_outside_lists_are_compared_too(): void
    {
        foreach ([['System', '<port>443</port>', '<port>8443</port>'], ['System', '<disableconsolemenu/>', ''], ['HA & virtual IPs', '198.51.100.2<', '198.51.100.9<'],
            ['NAT', '<mode>automatic</mode>', '<mode>disabled</mode>'], ['Logging', '<Syslog version="1.0.2"><general><enabled>1<', '<Syslog version="1.0.2"><general><enabled>0<'],
            ['Other', '<NewPlugin><general><enabled>1<', '<NewPlugin><general><enabled>0<']] as [$section, $from, $to]) {
            $d = $this->diff($this->xml(), $this->replace($from, $to));
            $this->assertSame([[$section, 'changed']], array_map(fn ($c) => [$c['section'], $c['type']], $d), $from);
        }
    }

    public function test_switching_an_entry_off_is_never_taken_for_a_default(): void
    {
        $x = $this->replace('<enabled>1</enabled><sequence>1</sequence>', '<sequence>1</sequence>');
        $y = $this->replace('<enabled>1</enabled><sequence>1</sequence>', '<enabled>0</enabled><sequence>1</sequence>');
        $this->assertSame([['enabled', null, '0']], $this->diff($x, $y)[0]['fields']);
    }

    public function test_the_order_of_rules_without_a_sequence_matters(): void
    {
        $a = '<rule><type>pass</type><interface>lan</interface><descr>First</descr></rule>';
        $b = '<rule><type>block</type><interface>lan</interface><descr>Second</descr></rule>';
        $y = $this->replace($a, '@@');
        $y = str_replace('@@', $b, $this->replace($b, $a, $y));
        $d = $this->diff($this->xml(), $y);
        $this->assertSame([['Firewall rules', 'order of the entries']], array_map(fn ($c) => [$c['section'], $c['label']], $d));
    }

    public function test_changed_secrets_are_reported_but_never_shown(): void
    {
        $n = (new ConfigNormalizer)->normalize($this->xml());
        $this->assertStringNotContainsString('SECRET', json_encode($n, JSON_THROW_ON_ERROR | JSON_PARTIAL_OUTPUT_ON_ERROR));
        $this->assertStringContainsString('PUBLICwg', json_encode($n));

        preg_match_all('/SECRET\w+/', $this->xml(), $m);
        $this->assertCount(12, array_unique($m[0]));
        foreach ($m[0] as $secret) {
            $d = $this->diff($this->xml(), $this->replace($secret, $secret.'2'));
            $this->assertCount(1, $d, $secret);
            $as = $secret === 'SECRETurl' ? 'https://user:(hidden)@mirror.example/geo' : '(hidden)';
            foreach ($d[0]['fields'] as [, $old, $new]) {
                $this->assertSame([$as, $as], [ConfigSemanticDiff::show($old), ConfigSemanticDiff::show($new)], $secret);
            }
        }
    }

    public function test_dangerous_or_foreign_files_are_refused(): void
    {
        foreach (['<opnsense/>', 'no xml', '<durgfw><a></durgfw>', '', '<!DOCTYPE x [<!ENTITY a "b">]><durgfw><t>&a;</t></durgfw>',
            '<!DOCTYPE x SYSTEM "file:///etc/passwd"><durgfw/>'] as $bad) {
            try {
                (new ConfigNormalizer)->normalize($bad);
                $this->fail($bad);
            } catch (\RuntimeException|\ValueError $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
