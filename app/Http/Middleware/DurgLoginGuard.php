<?php

namespace App\Http\Middleware;

use App\Rules\DurgPasswordPolicy;
use App\Support\DurgAudit;
use App\Support\DurgCaptcha;
use App\Support\DurgLockout;
use Closure;
use Illuminate\Http\Request;

/**
 * Sign-in protection (web group), the DURG-CMS counterpart of DURG-FW's
 * GUI_LOGIN_CAPTCHA and the management lockout:
 *  - a source address that is locked out cannot sign in, answer a second factor,
 *    request a password reset or set up the first administrator;
 *  - POST /login needs the CAPTCHA answer first; a wrong answer is a failed sign-in;
 *  - POST /setup needs the setup token the installer printed (DURG_SETUP_TOKEN),
 *    so nobody else on the network can claim a fresh installation;
 *  - whether the submitted password meets the policy is noted (not the password)
 *    so the sign-in listener can force a change.
 */
class DurgLoginGuard
{
    private const GUARDED = ['login', 'two-factor-challenge', 'forgot-password', 'reset-password', 'setup'];

    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethod('POST') || !in_array(trim($request->path(), '/'), self::GUARDED, true)) {
            return $next($request);
        }
        $path = trim($request->path(), '/');
        $ip = (string) $request->ip();

        if ($left = DurgLockout::blockedFor($ip)) {
            DurgAudit::log('blocked', ['path' => $path]);
            $min = (int) ceil($left / 60);
            $msg = "Too many failed sign-ins from this address. Try again in {$min} minute" . ($min === 1 ? '' : 's') . '.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 429)
                : back()->withInput($request->only('email'))->withErrors(['email' => $msg, 'code' => $msg])->setStatusCode(303);
        }

        if ($path === 'setup') {
            $token = (string) config('durg-security.setup_token', '');
            if ($token !== '' && !hash_equals($token, (string) $request->input('durg_setup_token'))) {
                DurgLockout::fail($ip, 'setup-token');
                DurgAudit::log('setup_token_rejected');
                return back()->withInput($request->except('password', 'password_confirmation', 'durg_setup_token'))
                    ->withErrors(['durg_setup_token' => 'Wrong setup token. It is printed by the installer; show it on the host with: durgctl setup-token']);
            }
        }

        if ($path === 'login') {
            if (DurgCaptcha::enabled() && !DurgCaptcha::check($request, $request->input('durg_captcha'))) {
                DurgLockout::fail($ip, 'captcha');
                DurgAudit::log('login_captcha_failed', ['email' => mb_substr((string) $request->input('email'), 0, 120)]);
                return back()->withInput($request->only('email', 'remember'))
                    ->withErrors(['durg_captcha' => 'The security check was not answered correctly. A new image is shown.']);
            }
            // remember only whether the password complies; the listener acts on it after sign-in
            $pw = (string) $request->input('password');
            $request->session()->put('durg.pw_compliant',
                DurgPasswordPolicy::problems($pw, DurgPasswordPolicy::namesFor(null)) === []);
        }

        return $next($request);
    }
}
