<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Password policy, the counterpart of DURG-FW's GUI_PW_MIN_LENGTH=12 and
 * GUI_PW_COMPLEXITY=1: at least 3 of the 4 character classes (lower case,
 * upper case, digits, other) and the user's name or e-mail name not contained
 * in the password. The length is enforced by Password::defaults() (see
 * DurgSecurityServiceProvider), so every upstream form that uses it is covered.
 */
class DurgPasswordPolicy implements ValidationRule
{
    public static function problems(string $password, array $names = []): array
    {
        $p = [];
        $min = (int) config('durg-security.password.min_length', 12);
        if (mb_strlen($password) < $min) {
            $p[] = "at least {$min} characters";
        }
        if (config('durg-security.password.complexity', true)) {
            $classes = (int) preg_match('/\p{Ll}/u', $password) + (int) preg_match('/\p{Lu}/u', $password)
                + (int) preg_match('/\d/', $password) + (int) preg_match('/[^\p{L}\d]/u', $password);
            if ($classes < 3) {
                $p[] = 'three of: lower case, upper case, digits, symbols';
            }
            $lower = mb_strtolower($password);
            foreach ($names as $n) {
                $n = mb_strtolower(trim((string) $n));
                if (mb_strlen($n) >= 3 && str_contains($lower, $n)) {
                    $p[] = 'not containing your name or e-mail name';
                    break;
                }
            }
        }
        return $p;
    }

    public static function namesFor($user = null): array
    {
        $req = request();
        $email = (string) ($req?->input('email') ?? $user?->email ?? '');
        return array_filter([
            $req?->input('name'), $user?->name,
            strstr($email, '@', true) ?: $email,
            $user?->email ? strstr($user->email, '@', true) : null,
        ]);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!config('durg-security.password.complexity', true) || !is_string($value)) {
            return;
        }
        // the length is reported by the Password rule itself
        foreach (self::problems($value, self::namesFor(auth()->user())) as $problem) {
            if (str_starts_with($problem, 'three of')) {
                $fail('The password must use ' . $problem . '.');
            } elseif (str_starts_with($problem, 'not containing')) {
                $fail('The password must not contain your name or e-mail name.');
            }
        }
    }
}
