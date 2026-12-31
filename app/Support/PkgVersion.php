<?php

namespace App\Support;

/**
 * DURG-CMS 3.3: compares two FreeBSD package versions, PORTVERSION[_REVISION][,EPOCH], as pkg(8) does.
 * Follows pkg_version_cmp() in libpkg/pkg_version.c (Oliver Eikemeier, Jeremy D. Lea; BSD licence).
 */
class PkgVersion
{
    private const STAGES = ['pl' => 0, 'alpha' => 2, 'beta' => 3, 'pre' => 17, 'rc' => 19];

    public static function compare(string $a, string $b): int
    {
        [$v1, $r1, $e1] = self::split($a);
        [$v2, $r2, $e2] = self::split($b);
        if ($e1 !== $e2) {
            return $e1 <=> $e2;
        }
        while (strcasecmp($v1, $v2) !== 0 && ($v1 !== '' || $v2 !== '')) {
            $end1 = $v1 === '' || $v1[0] === '+';
            $end2 = $v2 === '' || $v2[0] === '+';
            $c1 = $end1 ? [0, 0, 0] : self::component($v1);
            $c2 = $end2 ? [0, 0, 0] : self::component($v2);
            if ($end1 && $end2) {
                $v1 = substr($v1, 1);
                $v2 = substr($v2, 1);
            } elseif ($c1 !== $c2) {
                return $c1 <=> $c2;
            }
        }

        return $r1 <=> $r2;
    }

    /** @return array{0: string, 1: int, 2: int} version, revision, epoch */
    private static function split(string $v): array
    {
        $rev = $epoch = 0;
        if (($p = strrpos($v, ',')) !== false) {
            $epoch = (int) substr($v, $p + 1);
            $v = substr($v, 0, $p);
        }
        if (($p = strrpos($v, '_')) !== false) {
            $rev = (int) substr($v, $p + 1);
            $v = substr($v, 0, $p);
        }

        return [$v, $rev, $epoch];
    }

    /**
     * the next number - letter - patch level; $s keeps the rest
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private static function component(string &$s): array
    {
        $n = -1;
        $a = $pl = 0;
        $stage = false;
        if (preg_match('/\A\d+/', $s, $m)) {
            $n = (int) $m[0];
            $s = substr($s, strlen($m[0]));
        } elseif ($s[0] === '*') {
            $n = -2;
            $s = (string) strstr($s, '+');
        } else {
            $stage = true;
        }
        if (preg_match('/\A[a-z]+/i', $s, $m)) {
            $w = strtolower($m[0]);
            $known = strlen($w) > 1 ? (self::STAGES[$w] ?? null) : null;
            if ($known !== null && ! $stage) {
                // 1rc1 = 1.rc1
                $w = '';
            } else {
                $a = $known ?? ord($w[0]) - ord('a') + 2;
                $s = substr($s, strlen($w));
                $pl = -1;
                if (preg_match('/\A\d+/', $s, $p)) {
                    $pl = (int) $p[0];
                    $s = substr($s, strlen($p[0]));
                }
            }
        }
        $s = (string) preg_replace('/\A[^0-9a-z+*]+/i', '', $s);

        return [$n, $a, $pl];
    }
}
