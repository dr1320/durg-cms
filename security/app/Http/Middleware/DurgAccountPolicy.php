<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Account policy for signed-in users (web group):
 *  - DURG_PW_FORCE_CHANGE (DURG-FW GUI_FORCE_PW_CHANGE): a user who signed in with a
 *    password that does not meet the policy can only use the profile page until it
 *    is changed;
 *  - DURG_REQUIRE_2FA=admins|all (DURG-FW GUI_MFA_TOTP): those users can only use the
 *    profile page until two-factor sign-in is confirmed. Off by default, as on
 *    DURG-FW: switch it on once the administrators have enrolled.
 */
class DurgAccountPolicy
{
    // always reachable: profile, password change, two-factor set-up, password confirm, sign-out
    private const ALLOWED = ['#^/profile#', '#^/user/(password|two-factor|confirmed-two-factor|confirm-password|confirmed-password)#',
        '#^/logout$#', '#^/two-factor#', '#^/broadcasting/#', '#^/durg/captcha#', '#^/manifest#'];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }
        $p = '/' . ltrim($request->path(), '/');
        foreach (self::ALLOWED as $re) {
            if (preg_match($re, $p)) {
                return $next($request);
            }
        }
        $s = $request->session();

        if ($s->get('durg.pw_change_required')) {
            // cleared as soon as the stored hash changes (the user set a new password)
            if (!hash_equals((string) $s->get('durg.pw_hash'), hash('sha256', (string) $user->getAuthPassword()))) {
                $s->forget(['durg.pw_change_required', 'durg.pw_hash']);
            } else {
                return $this->toProfile($request, 'Your password does not meet the DURG-CMS password policy (at least '
                    . config('durg-security.password.min_length') . ' characters, three of: lower case, upper case, digits, symbols). Change it to continue.');
            }
        }

        $need = config('durg-security.require_2fa', 'off');
        if ($need !== 'off' && ($need === 'all' || $user->role === 'admin') && empty($user->two_factor_confirmed_at)) {
            return $this->toProfile($request, 'Two-factor sign-in is required for your account. Set it up below to continue.');
        }
        return $next($request);
    }

    private function toProfile(Request $request, string $msg)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg], 403);
        }
        return redirect('/profile')->with('warning', $msg);
    }
}
