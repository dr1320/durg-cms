<?php

/**
 * Helper of scripts/check.sh: compares tool output with the baselines in quality/ and writes the audit report.
 * Plain PHP without packages, so the report exists even when nothing could be installed.
 *
 * Exit codes of the comparisons: 0 pass, 1 fail, 3 the tool gave no usable answer (NOT RUN).
 */
const PASS = 0;
const FAIL = 1;
const NOT_RUN = 3;

function json_file(string $f): ?array
{
    $j = json_decode((string) @file_get_contents($f), true);

    return is_array($j) ? $j : null;
}

function done(string $detailFile, int $rc, string $detail): int
{
    file_put_contents($detailFile, $detail);
    echo $detail, "\n";

    return $rc;
}

/** baseline lines without comments and blanks */
function baseline(string $f): array
{
    $l = array_map('trim', @file($f) ?: []);

    return array_values(array_filter($l, fn ($x) => $x !== '' && $x[0] !== '#'));
}

function pint(string $json, string $base, string $out): int
{
    $j = json_file($json);
    // Pint writes {"result", "files": [{"path"}]} for coding agents and {"files": [{"name"}], "time"} for everybody else
    if ($j === null || ! (isset($j['result']) || (isset($j['files'], $j['time'])))) {
        return done($out, NOT_RUN, 'Pint gave no result');
    }
    $bad = array_map(fn ($f) => (string) ($f['path'] ?? $f['name'] ?? '?'), $j['files'] ?? []);
    $known = baseline($base);
    $new = array_values(array_diff($bad, $known));
    foreach ($new as $f) {
        echo "$f\n";
    }
    $fixed = count(array_diff($known, $bad));

    return $new
        ? done($out, FAIL, count($new).' file(s) not in the baseline: '.implode(', ', array_slice($new, 0, 3)).(count($new) > 3 ? ', ...' : ''))
        : done($out, PASS, count($bad).' known file(s) in the baseline'.($fixed ? ", $fixed baseline line(s) can be removed" : ''));
}

function shellcheck(string $json, string $base, string $out): int
{
    $j = json_file($json);
    if ($j === null) {
        return done($out, NOT_RUN, 'ShellCheck gave no result');
    }
    $known = [];
    foreach (baseline($base) as $l) {
        [$n, $file, $code] = preg_split('/\s+/', $l);
        $known["$file $code"] = (int) $n;
    }
    $now = [];
    foreach ($j as $c) {
        $now["{$c['file']} SC{$c['code']}"][] = $c;
    }
    $new = 0;
    foreach ($now as $k => $list) {
        if (count($list) > ($known[$k] ?? 0)) {
            $new += count($list) - ($known[$k] ?? 0);
            foreach ($list as $c) {
                echo "{$c['file']}:{$c['line']} SC{$c['code']} {$c['message']}\n";
            }
        }
    }

    return $new ? done($out, FAIL, "$new new finding(s)") : done($out, PASS, count($j).' known finding(s) in the baseline');
}

function composer_audit(string $json, string $out): int
{
    $j = json_file($json);
    if ($j === null || ! array_key_exists('advisories', $j)) {
        return done($out, NOT_RUN, 'no answer from the advisory database (network?)');
    }
    $n = 0;
    foreach ($j['advisories'] as $pkg => $list) {
        foreach ($list as $a) {
            $n++;
            echo "$pkg: ", $a['cve'] ?? '-', ' ', $a['title'] ?? '', "\n";
        }
    }
    $ab = count($j['abandoned'] ?? []);

    return done($out, $n ? FAIL : PASS, "$n advisories".($ab ? ", $ab abandoned package(s)" : ''));
}

function npm_audit(string $json, string $out): int
{
    $j = json_file($json);
    $v = $j['metadata']['vulnerabilities'] ?? null;
    if ($v === null || isset($j['error'])) {
        return done($out, NOT_RUN, 'no answer from the npm registry (network?)');
    }
    foreach ($j['vulnerabilities'] ?? [] as $name => $x) {
        echo "$name: {$x['severity']} {$x['range']}\n";
    }

    return done($out, $v['total'] ? FAIL : PASS, "{$v['total']} vulnerable package(s)");
}

function licence_ok(array $options, array $allowed): bool
{
    foreach ($options as $o) {
        foreach (preg_split('/\s+OR\s+/i', trim($o, '() ')) as $one) {
            $all = array_map(fn ($x) => trim($x, '() '), preg_split('/\s+AND\s+/i', $one));
            if (! array_diff($all, $allowed)) {
                return true;
            }
        }
    }

    return false;
}

function licenses(string $composer, string $npm, string $policy, string $out): int
{
    $c = json_file($composer);
    $n = json_file($npm);
    $p = json_file($policy);
    if ($c === null || $n === null || $p === null) {
        return done($out, FAIL, 'cannot read the lock files or the policy');
    }
    $pk = [];
    foreach (array_merge($c['packages'], $c['packages-dev']) as $x) {
        $pk['php '.$x['name']] = (array) ($x['license'] ?? []);
    }
    foreach ($n['packages'] as $path => $x) {
        if ($path !== '') {
            $pk['npm '.preg_replace('#^.*node_modules/#', '', $path)] = array_filter([(string) ($x['license'] ?? '')]);
        }
    }
    $bad = [];
    foreach ($pk as $name => $lic) {
        if (! licence_ok($lic, $p['allowed']) && ! isset($p['exceptions'][$name])) {
            $bad[] = $name.' ('.(implode(' or ', $lic) ?: 'no licence').')';
        }
    }
    foreach ($bad as $b) {
        echo "$b\n";
    }

    return $bad
        ? done($out, FAIL, count($bad).' package(s) need a licence review: '.implode(', ', array_slice($bad, 0, 3)))
        : done($out, PASS, count($pk).' packages, '.count($p['exceptions']).' exception(s)');
}

/** rows of a results file: id, title, status, seconds, detail */
function rows(string $f): array
{
    return array_map(fn ($l) => array_pad(explode("\t", rtrim($l, "\n")), 5, ''), @file($f) ?: []);
}

function set_row(string $f, string $id, string $st, string $sec, string $detail): int
{
    $o = '';
    foreach (rows($f) as $r) {
        if ($r[0] === $id) {
            [$r[2], $r[3], $r[4]] = [$st, $sec, trim((string) preg_replace('/\s+/', ' ', $detail))];
        }
        $o .= implode("\t", $r)."\n";
    }

    return file_put_contents($f, $o) === false ? 1 : 0;
}

/** one table; an unknown status is treated as NOT RUN, never as PASS */
function table(array $rows, array &$n): string
{
    $o = "| Result | Check | Detail |\n|---|---|---|\n";
    foreach ($rows as $r) {
        $st = in_array($r[2], ['PASS', 'FAIL'], true) ? $r[2] : 'NOT RUN';
        $n[$st]++;
        $o .= "| $st | {$r[1]} | ".str_replace('|', '\|', $r[4])." |\n";
    }

    return $o;
}

function verdict(array $n): array
{
    $t = "{$n['PASS']} passed, {$n['FAIL']} failed, {$n['NOT RUN']} not run";

    return $n['FAIL'] ? [1, "**FAILED** - $t"] : ($n['NOT RUN'] || ! $n['PASS'] ? [2, "**INCOMPLETE** - $t"] : [0, "**PASSED** - $t"]);
}

function report(string $f, string $label, string $rev, string $out): int
{
    $n = ['PASS' => 0, 'FAIL' => 0, 'NOT RUN' => 0];
    $t = table(rows($f), $n);
    [$rc, $v] = verdict($n);
    file_put_contents($out, "# DURG-CMS audit report\n\nRun: $label · revision $rev · ".gmdate('Y-m-d H:i')." UTC\n\n$v\n\n$t");
    echo str_replace('**', '', $v), "\nReport: $out\n";

    return $rc;
}

/** the final CI job: one section per expected run; a run without results (skipped, cancelled, lost) is NOT RUN */
function merge(string $dir, string $out, array $labels): int
{
    $n = ['PASS' => 0, 'FAIL' => 0, 'NOT RUN' => 0];
    $o = '';
    foreach ($labels as $l) {
        $r = rows("$dir/$l/results.tsv");
        $o .= "\n## $l\n\n".table($r ?: [['', 'All checks', 'NOT RUN', '0', 'no results: the job was skipped, cancelled or did not start']], $n);
    }
    [$rc, $v] = verdict($n);
    file_put_contents($out, "# DURG-CMS audit report\n\n$v\n$o");
    echo file_get_contents($out);

    return $rc;
}

$a = array_slice($argv, 2);
exit(match ($argv[1] ?? '') {
    'pint' => pint(...$a),
    'shellcheck' => shellcheck(...$a),
    'composer-audit' => composer_audit(...$a),
    'npm-audit' => npm_audit(...$a),
    'licenses' => licenses(...$a),
    'set' => set_row(...$a),
    'report' => report(...$a),
    'merge' => merge($a[0], $a[1], array_slice($a, 2)),
    default => 64,
});
