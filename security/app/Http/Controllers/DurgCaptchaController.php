<?php

namespace App\Http\Controllers;

use App\Support\DurgCaptcha;
use Illuminate\Http\Request;

/** GET /durg/captcha: a new sign-in CAPTCHA image for this session (DURG-FW GUI_LOGIN_CAPTCHA). */
class DurgCaptchaController extends Controller
{
    public function __invoke(Request $request)
    {
        return response(DurgCaptcha::issue($request), 200, [
            'Content-Type'            => 'image/svg+xml',
            'Cache-Control'           => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options'  => 'nosniff',
        ]);
    }
}
