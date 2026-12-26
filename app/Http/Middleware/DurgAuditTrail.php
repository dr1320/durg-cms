<?php

namespace App\Http\Middleware;

use App\Support\DurgAudit;
use Closure;
use Illuminate\Http\Request;

/**
 * One audit line per change (POST, PUT, PATCH, DELETE) made in DURG-CMS, the
 * counterpart of DURG-FW's AUDITD=1: who, from where, which action on which
 * firewall/company/user, and the result code. Request bodies are never logged.
 */
class DurgAuditTrail
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && !in_array(trim($request->path(), '/'), ['login', 'broadcasting/auth'], true)) {
            $route = $request->route();
            $params = [];
            foreach ((array) $route?->parameters() as $k => $v) {
                $params[$k] = is_object($v) && method_exists($v, 'getKey') ? $v->getKey() : (is_scalar($v) ? (string) $v : null);
            }
            DurgAudit::log('change', [
                'method' => $request->method(),
                'route'  => $route?->getName(),
                'path'   => '/' . ltrim($request->path(), '/'),
                'params' => $params,
                'status' => $response->getStatusCode(),
            ]);
        }
        return $response;
    }
}
