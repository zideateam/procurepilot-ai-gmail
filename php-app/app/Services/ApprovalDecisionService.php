<?php

namespace App\Services;

use App\Models\ApprovalStep;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ApprovalDecisionService
{
    public function approve(ApprovalStep $step, User $actor, ?string $note = null): ApprovalStep
    {
        $requisition = $step->requisition;

        if ($actor->organization_id !== $requisition->organization_id || ! $actor->hasRole($step->required_role)) {
            throw new AuthorizationException('The actor is not authorized for this approval step.');
        }
        if ($step->status !== 'PENDING') {
            throw new AuthorizationException('Only pending approval steps can be decided.');
        }

        return DB::transaction(function () use ($step, $actor, $note, $requisition) {
            $step->forceFill(['approver_user_id' => $actor->id, 'status' => 'APPROVED', 'decision_note' => $note, 'decided_at' => now()])->save();
            AuditEvent::create([
                'organization_id' => $requisition->organization_id,
                'actor_user_id' => $actor->id,
                'event_type' => 'approval_step.approved',
                'auditable_type' => ApprovalStep::class,
                'auditable_id' => $step->id,
                'metadata' => ['requisition_id' => $requisition->id],
                'occurred_at' => now(),
            ]);

            return $step->refresh();
        });
    }
}
