<?php

namespace App\Http\Controllers;

use App\Models\FirewallAlert;
use App\Support\DurgAudit;
use Illuminate\Http\Request;

/**
 * DURG-CMS 2.9.0: acknowledge an alert of the fleet dashboard (or take the acknowledgement back).
 * An acknowledged alert stays open until its rule no longer matches; it no longer counts in the
 * Critical / High / Warning tiles. Read-only users cannot acknowledge; users of a company only reach
 * the alerts of their company's units. Every change goes to the audit trail with the comment.
 */
class FirewallAlertController extends Controller
{
    public function acknowledge(Request $request, FirewallAlert $alert)
    {
        $user = $request->user();
        abort_unless($user->isGlobalAdmin() || $alert->firewall?->company_id === $user->company_id, 404);
        abort_if($user->isReadOnly(), 403);

        $v = $request->validate([
            'comment' => ['nullable', 'string', 'max:500'],
            'undo' => ['nullable', 'boolean'],
        ]);
        $undo = (bool) ($v['undo'] ?? false);
        $comment = isset($v['comment']) ? trim(preg_replace('/[^\P{C}]/u', ' ', $v['comment'])) : null;

        $alert->update($undo
            ? ['acknowledged_at' => null, 'acknowledged_by' => null, 'ack_comment' => null]
            : ['acknowledged_at' => now(), 'acknowledged_by' => $user->id, 'ack_comment' => $comment ?: null]);

        $alert->record($undo ? 'unacknowledged' : 'acknowledged', $undo ? null : $comment, $user->id);

        DurgAudit::log($undo ? 'alert.unacknowledge' : 'alert.acknowledge', [
            'alert' => $alert->id,
            'firewall' => $alert->firewall?->name,
            'rule' => $alert->rule_key,
            'severity' => $alert->severity,
            'comment' => $undo ? null : $comment,
        ]);

        return response()->json([
            'ok' => true,
            'acknowledged' => !$undo,
            'ack_by' => $undo ? null : $user->name,
            'ack_at' => $undo ? null : $alert->acknowledged_at?->toDateTimeString(),
            'ack_comment' => $undo ? null : $alert->ack_comment,
        ]);
    }
}
