<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/* scripts/check-lib.php: the audit report never shows a check that did not run as passed */
class CheckReportTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/check-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
    }

    private function lib(string ...$args): array
    {
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__, 2).'/scripts/check-lib.php', ...$args])).' 2>&1', $out, $rc);

        return [$rc, implode("\n", $out)];
    }

    private function file(string $name, string $text): string
    {
        $f = $this->dir.'/'.$name;
        @mkdir(dirname($f), 0700, true);
        file_put_contents($f, $text);

        return $f;
    }

    public function test_a_job_without_results_is_not_run(): void
    {
        $this->file('PHP 8.4/results.tsv', "phpunit\tPHPUnit\tPASS\t3\tOK\n");
        [$rc, $out] = $this->lib('merge', $this->dir, $this->dir.'/r.md', 'PHP 8.4', 'PHP 8.5');
        $this->assertSame(2, $rc);
        $this->assertStringContainsString('**INCOMPLETE** - 1 passed, 0 failed, 1 not run', $out);
        $this->assertStringContainsString('| NOT RUN | All checks |', $out);
    }

    public function test_an_unknown_status_is_not_run_and_a_failure_wins(): void
    {
        $f = $this->file('results.tsv', "a\tA\tskipped\t0\t\nb\tB\tPASS\t0\t\n");
        $this->assertSame(2, $this->lib('report', $f, 'x', 'r', $this->dir.'/r.md')[0]);
        $this->assertStringContainsString('| NOT RUN | A |', file_get_contents($this->dir.'/r.md'));
        $this->lib('set', $f, 'b', 'FAIL', '1', 'broken');
        $this->assertSame(1, $this->lib('report', $f, 'x', 'r', $this->dir.'/r.md')[0]);
    }

    public function test_only_a_complete_run_passes(): void
    {
        $f = $this->file('results.tsv', "a\tA\tPASS\t0\t\n");
        $this->assertSame(0, $this->lib('report', $f, 'x', 'r', $this->dir.'/r.md')[0]);
        $this->assertSame(2, $this->lib('report', $this->file('empty.tsv', ''), 'x', 'r', $this->dir.'/r.md')[0]);
    }

    public function test_an_audit_without_an_answer_is_not_run(): void
    {
        $d = $this->dir.'/d';
        $this->assertSame(3, $this->lib('composer-audit', $this->file('c.json', ''), $d)[0]);
        $this->assertSame(3, $this->lib('npm-audit', $this->file('n.json', '{"error":{"code":"ENOTFOUND"}}'), $d)[0]);
        $this->assertSame(0, $this->lib('composer-audit', $this->file('c.json', '{"advisories":[],"abandoned":[]}'), $d)[0]);
        $this->assertSame(1, $this->lib('composer-audit', $this->file('c.json', '{"advisories":{"a/b":[{"cve":"CVE-0000-0001","title":"t"}]}}'), $d)[0]);
        $this->assertSame(1, $this->lib('npm-audit', $this->file('n.json', '{"vulnerabilities":{"a":{"severity":"low","range":"*"}},"metadata":{"vulnerabilities":{"total":1}}}'), $d)[0]);
    }

    public function test_only_findings_outside_the_baseline_fail(): void
    {
        $b = $this->file('b.txt', "# known\napp/Old.php\n");
        $d = $this->dir.'/d';
        $this->assertSame(0, $this->lib('pint', $this->file('p.json', '{"result":"fail","files":[{"path":"app/Old.php"}]}'), $b, $d)[0]);
        $this->assertSame(1, $this->lib('pint', $this->file('p.json', '{"result":"fail","files":[{"path":"app/New.php"}]}'), $b, $d)[0]);
        $b = $this->file('s.txt', "1 a.sh SC2046\n");
        $one = '{"file":"a.sh","line":1,"code":2046,"message":"m"}';
        $this->assertSame(0, $this->lib('shellcheck', $this->file('s.json', "[$one]"), $b, $d)[0]);
        $this->assertSame(1, $this->lib('shellcheck', $this->file('s.json', "[$one,$one]"), $b, $d)[0]);
    }

    public function test_a_package_needs_an_allowed_licence(): void
    {
        $policy = $this->file('p.json', '{"allowed":["MIT"],"exceptions":{"php x/lgpl":"why"}}');
        $lock = fn (string $lic) => $this->file('c.lock', '{"packages":[{"name":"x/lgpl","license":["LGPL-2.1"]},{"name":"x/y","license":['.$lic.']}],"packages-dev":[]}');
        $npm = $this->file('n.lock', '{"packages":{"":{},"node_modules/z":{"license":"(GPL-3.0 OR MIT)"}}}');
        $d = $this->dir.'/d';
        $this->assertSame(0, $this->lib('licenses', $lock('"MIT"'), $npm, $policy, $d)[0]);
        $this->assertSame(1, $this->lib('licenses', $lock('"AGPL-3.0"'), $npm, $policy, $d)[0]);
        $this->assertSame(1, $this->lib('licenses', $lock(''), $npm, $policy, $d)[0]);
    }
}
