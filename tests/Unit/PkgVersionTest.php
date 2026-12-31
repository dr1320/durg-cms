<?php

namespace Tests\Unit;

use App\Support\PkgVersion;
use PHPUnit\Framework\TestCase;

/* DURG-CMS 3.3: FreeBSD package versions; the first block is the test of pkg(8) itself (tests/frontend/version.sh) */
class PkgVersionTest extends TestCase
{
    public function test_versions_compare_like_pkg(): void
    {
        foreach ([['1', '<', '2'], ['2', '>', '1'], ['2', '=', '2'], ['2', '<', '1,1'], ['1.pl1', '<', '1.alpha1'], ['1.alpha1', '<', '1.beta1'], ['1.beta1', '<', '1.pre1'],
            ['1.pre1', '<', '1.rc1'], ['1.rc1', '<', '1'], ['1.pl1', '<', '1.snap1'], ['1.snap1', '>', '1.alpha1'],
            // the rules in the comments of pkg_version.c
            ['10', '=', '10.0.0'], ['10..1', '=', '10.1'], ['10', '<', '10a'], ['10a', '<', '10b'], ['10.a', '<', '10'], ['10alpha', '<', '10'], ['1.d2', '=', '1.dev2'],
            ['2.*', '<', '2pl1'], ['2.9f7', '<', '3.*'], ['1.0.1:2003.09.16', '>', '1.0'],
            // revisions, epochs and versions as they occur
            ['8.5.12', '>', '8.5.9'], ['3.0.18_1,1', '>', '3.0.18,1'], ['3.0.18_2,1', '<', '3.0.19,1'], ['1.1.1w', '<', '3.0.0'], ['1.1.1w', '>', '1.1.1k'], ['9.20.4', '<', '9.20.4_1'], ['1.0+git', '<', '1.0'], ['1.0+1', '>', '1.0'], ['1.0+a', '<', '1.0+b'],
        ] as [$a, $op, $b]) {
            $want = ['<' => -1, '=' => 0, '>' => 1][$op];
            $this->assertSame($want, PkgVersion::compare($a, $b), "{$a} {$op} {$b}");
            $this->assertSame(-$want, PkgVersion::compare($b, $a), "{$b} against {$a}");
        }
    }
}
