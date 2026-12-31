<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\User;
use App\Support\DurgAudit;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * DURG-CMS 3.3: a second person decides about high-impact work. A decision is bound to the hash of what was shown, is
 * valid until it expires and can be used once. When no second administrator is available, a global administrator may
 * override with a written reason; the override is audited and waits for a review.
 */
class TwoPersonRule
{
    public function decide(string $type, int $id, string $hash, ?int $requester, User $user, string $decision, ?string $reason, ?CarbonInterface $expires): Approval
    {
        $reason = trim((string) $reason);
        if ($decision === 'override') {
            if (! $user->isGlobalAdmin()) {
                throw new RuntimeException('Only a global administrator can override the approval.');
            }
            if ($this->current($type, $id, $hash)?->decision === 'rejected') {
                throw new RuntimeException('Another administrator rejected this; it cannot be overridden.');
            }
            if (mb_strlen($reason) < 10) {
                throw new RuntimeException('Write down why no second person can approve (at least 10 characters).');
            }
        } else {
            if (! $user->isAdmin()) {
                throw new RuntimeException('Only an administrator can approve or reject.');
            }
            if ($decision === 'approved' && $requester === $user->id) {
                throw new RuntimeException('You cannot approve your own work; another administrator has to.');
            }
        }
        $a = Approval::create(['subject_type' => $type, 'subject_id' => $id, 'hash' => $hash, 'decision' => $decision, 'requested_by' => $requester,
            'decided_by' => $user->id, 'reason' => $reason !== '' ? mb_substr($reason, 0, 500) : null, 'expires_at' => $expires]);
        DurgAudit::log('approval-'.$decision, ['type' => $type, 'id' => $id, 'hash' => substr($hash, 0, 16), 'reason' => $a->reason]);

        return $a;
    }

    /** the decision in force for this content */
    public function current(string $type, int $id, string $hash): ?Approval
    {
        $a = Approval::with('decidedBy')->where('subject_type', $type)->where('subject_id', $id)->orderByDesc('id')->first();

        return $a && hash_equals($a->hash, $hash) && $a->used_at === null && ($a->expires_at === null || $a->expires_at->isFuture()) ? $a : null;
    }

    /** takes the approval; false when there is none, or it was used at the same moment by another request */
    public function consume(string $type, int $id, string $hash): bool
    {
        $a = $this->current($type, $id, $hash);

        return $a && $a->decision !== 'rejected' && Approval::whereKey($a->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }
}
