<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * DURG-CMS sign-in CAPTCHA, the counterpart of DURG-FW's GUI_LOGIN_CAPTCHA:
 * six capitals/digits, drawn as an SVG with no GD and nothing fetched; single use,
 * valid for 5 minutes, checked before the password.
 *
 * The characters are drawn as jittered dot-matrix shapes (no <text> element), so
 * the answer is not in the page source. Only a hash of the answer is kept, in the
 * session. This raises the cost of scripted password guessing; it is not a
 * substitute for strong passwords, the per-source lockout or two-factor sign-in.
 */
class DurgCaptcha
{
    // No look-alikes: 0/O/Q/D, 1/I/L, 2/Z, 5/S, 6/G, 8/B are left out.
    private const ALPHABET = 'ACEFHJKMNPRTUVWXY34679';

    // 5x7 dot-matrix glyphs, one string per row, '#' = dot.
    private const GLYPHS = [
        'A' => ['.###.', '#...#', '#...#', '#####', '#...#', '#...#', '#...#'],
        'C' => ['.###.', '#...#', '#....', '#....', '#....', '#...#', '.###.'],
        'E' => ['#####', '#....', '#....', '####.', '#....', '#....', '#####'],
        'F' => ['#####', '#....', '#....', '####.', '#....', '#....', '#....'],
        'H' => ['#...#', '#...#', '#...#', '#####', '#...#', '#...#', '#...#'],
        'J' => ['..###', '...#.', '...#.', '...#.', '...#.', '#..#.', '.##..'],
        'K' => ['#...#', '#..#.', '#.#..', '##...', '#.#..', '#..#.', '#...#'],
        'M' => ['#...#', '##.##', '#.#.#', '#.#.#', '#...#', '#...#', '#...#'],
        'N' => ['#...#', '##..#', '#.#.#', '#..##', '#...#', '#...#', '#...#'],
        'P' => ['####.', '#...#', '#...#', '####.', '#....', '#....', '#....'],
        'R' => ['####.', '#...#', '#...#', '####.', '#.#..', '#..#.', '#...#'],
        'T' => ['#####', '..#..', '..#..', '..#..', '..#..', '..#..', '..#..'],
        'U' => ['#...#', '#...#', '#...#', '#...#', '#...#', '#...#', '.###.'],
        'V' => ['#...#', '#...#', '#...#', '#...#', '#...#', '.#.#.', '..#..'],
        'W' => ['#...#', '#...#', '#...#', '#.#.#', '#.#.#', '##.##', '#...#'],
        'X' => ['#...#', '#...#', '.#.#.', '..#..', '.#.#.', '#...#', '#...#'],
        'Y' => ['#...#', '#...#', '.#.#.', '..#..', '..#..', '..#..', '..#..'],
        '3' => ['####.', '....#', '....#', '.###.', '....#', '....#', '####.'],
        '4' => ['...#.', '..##.', '.#.#.', '#..#.', '#####', '...#.', '...#.'],
        '6' => ['.###.', '#....', '#....', '####.', '#...#', '#...#', '.###.'],
        '7' => ['#####', '....#', '...#.', '..#..', '.#...', '.#...', '.#...'],
        '9' => ['.###.', '#...#', '#...#', '.####', '....#', '....#', '.###.'],
    ];

    private const SESSION_KEY = 'durg_captcha';

    public static function enabled(): bool
    {
        if (!config('durg-security.captcha.enabled', true)) {
            return false;
        }
        // break-glass, like "durg-captcha off --for 2h": durgctl captcha off --for 2h
        $until = (int) cache()->get('durg:captcha:off_until', 0);
        return $until < time();
    }

    /** New challenge for this session; returns the SVG. */
    public static function issue(Request $request): string
    {
        $len = (int) config('durg-security.captcha.length', 6);
        $code = '';
        for ($i = 0; $i < $len; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $request->session()->put(self::SESSION_KEY, [
            'hash'    => hash_hmac('sha256', $code, (string) config('app.key')),
            'expires' => time() + (int) config('durg-security.captcha.ttl_seconds', 300),
        ]);
        return self::svg($code);
    }

    /** Checks and always consumes the challenge (single use). */
    public static function check(Request $request, ?string $answer): bool
    {
        $c = $request->session()->pull(self::SESSION_KEY);
        if (!is_array($c) || ($c['expires'] ?? 0) < time() || !is_string($answer)) {
            return false;
        }
        $answer = strtoupper(preg_replace('/\s+/', '', $answer));
        if (!preg_match('/\A[A-Z0-9]{4,10}\z/', $answer)) {
            return false;
        }
        return hash_equals((string) $c['hash'], hash_hmac('sha256', $answer, (string) config('app.key')));
    }

    private static function svg(string $code): string
    {
        $w = 40 + strlen($code) * 34;
        $h = 64;
        $r = fn (float $a, float $b) => $a + (random_int(0, 1000) / 1000) * ($b - $a);
        $o = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" role="img" aria-label="Security check image">';
        $o .= '<rect width="100%" height="100%" fill="#F2F5FA"/>';
        // noise: lines and dots in the glyph colours
        for ($i = 0; $i < 7; $i++) {
            $o .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="%.1f" opacity=".55"/>',
                $r(0, $w), $r(0, $h), $r(0, $w), $r(0, $h), $i % 2 ? '#1A5FE0' : '#0B2D5B', $r(0.8, 1.8));
        }
        for ($i = 0; $i < 60; $i++) {
            $o .= sprintf('<circle cx="%.1f" cy="%.1f" r="%.1f" fill="#4A5A73" opacity=".35"/>', $r(0, $w), $r(0, $h), $r(0.6, 1.6));
        }
        foreach (str_split($code) as $i => $ch) {
            $cell = 5.2;
            $x0 = 22 + $i * 34 + $r(-3, 3);
            $y0 = 12 + $r(-4, 4);
            $rot = $r(-14, 14);
            $cx = $x0 + 2.5 * $cell;
            $cy = $y0 + 3.5 * $cell;
            $o .= sprintf('<g transform="rotate(%.1f %.1f %.1f)" fill="%s">', $rot, $cx, $cy, $i % 2 ? '#0B2D5B' : '#123F80');
            foreach (self::GLYPHS[$ch] as $row => $bits) {
                for ($col = 0; $col < 5; $col++) {
                    if ($bits[$col] === '#') {
                        $o .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1"/>',
                            $x0 + $col * $cell + $r(-0.7, 0.7), $y0 + $row * $cell + $r(-0.7, 0.7), $r(3.8, 4.8), $r(3.8, 4.8));
                    }
                }
            }
            $o .= '</g>';
        }
        return $o . '</svg>';
    }
}
