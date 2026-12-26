<?php

namespace App\Http\Controllers;

use App\Models\FirewallAlert;
use App\Models\FirewallIpBlock;
use App\Services\DurgIpBlocker;
use Illuminate\Http\Request;

/**
 * DURG-CMS 3.2: block the source of an alert on its unit for a limited time, or remove such a block.
 * Same access as acknowledging: not for read-only users; company users only for their company's units.
 */
class FirewallIpBlockController extends Controller
{
    public function store(Request $request, FirewallAlert $alert, DurgIpBlocker $blocker)
    {
        $user = $request->user();
        abort_unless($user->isGlobalAdmin() || $alert->firewall?->company_id === $user->company_id, 404);
        abort_if($user->isReadOnly(), 403);

        $v = $request->validate([
            'ip' => ['required', 'ip'],
            'hours' => ['required', 'integer', 'in:' . implode(',', DurgIpBlocker::HOURS)],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $comment = isset($v['comment']) ? trim(preg_replace('/[^\P{C}]/u', ' ', $v['comment'])) ?: null : null;

        try {
            $b = $blocker->block($alert, $v['ip'], (int) $v['hours'], $user, $comment);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        return response()->json(['ok' => true, 'block' => self::row($b)]);
    }

    public function destroy(Request $request, FirewallIpBlock $block, DurgIpBlocker $blocker)
    {
        $user = $request->user();
        abort_unless($user->isGlobalAdmin() || $block->firewall?->company_id === $user->company_id, 404);
        abort_if($user->isReadOnly(), 403);

        try {
            $blocker->remove($block, 'manual', $user);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Not removed: ' . $e->getMessage()], 422);
        }
        return response()->json(['ok' => true]);
    }

    public static function row(FirewallIpBlock $b): array
    {
        return [
            'id' => $b->id,
            'ip' => $b->ip,
            'hours' => $b->hours,
            'expires_at' => $b->expires_at?->toDateTimeString(),
            'by' => $b->createdBy?->name,
            'comment' => $b->comment,
            'remove_url' => route('ip-blocks.destroy', $b),
        ];
    }
}
