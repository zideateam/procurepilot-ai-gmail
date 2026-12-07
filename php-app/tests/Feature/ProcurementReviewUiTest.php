<?php

namespace Tests\Feature;

use App\Models\ApprovalStep;
use App\Models\Organization;
use App\Models\Requisition;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementReviewUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_inbox_require_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/procurement/inbox')->assertRedirect('/login');
    }

    public function test_other_tenant_cannot_open_message_or_requisition(): void
    {
        $first = Organization::create(['name' => 'First', 'slug' => 'first']);
        $second = Organization::create(['name' => 'Second', 'slug' => 'second']);
        $user = User::factory()->create(['organization_id' => $first->id]);
        $owner = User::factory()->create(['organization_id' => $second->id]);
        $requisition = Requisition::create(['organization_id' => $second->id, 'requester_user_id' => $owner->id, 'reference' => 'REQ-SYNTHETIC', 'department' => 'Sales', 'status' => 'DRAFT', 'estimated_total' => '10.00', 'currency' => 'BDT', 'human_review_required' => true, 'idempotency_key' => '00000000-0000-0000-0000-000000000721']);
        $this->actingAs($user)->get(route('procurement.requisitions.show', $requisition))->assertNotFound();
    }

    public function test_only_finance_role_can_record_human_decision(): void
    {
        $organization = Organization::create(['name' => 'UI', 'slug' => 'ui']);
        $requester = User::factory()->create(['organization_id' => $organization->id]);
        $approver = User::factory()->create(['organization_id' => $organization->id]);
        $role = Role::create(['code' => 'finance_approver', 'name' => 'Finance approver']);
        $approver->roles()->attach($role);
        $requisition = Requisition::create(['organization_id' => $organization->id, 'requester_user_id' => $requester->id, 'reference' => 'REQ-APPROVAL', 'department' => 'Sales', 'status' => 'SUBMITTED', 'estimated_total' => '10.00', 'currency' => 'BDT', 'human_review_required' => true, 'idempotency_key' => '00000000-0000-0000-0000-000000000722']);
        $step = ApprovalStep::create(['requisition_id' => $requisition->id, 'required_role' => 'finance_approver', 'step_order' => 1, 'status' => 'PENDING']);
        $this->actingAs($requester)->post(route('procurement.approvals.decide', $step), ['decision' => 'APPROVED'])->assertForbidden();
        $this->actingAs($approver)->post(route('procurement.approvals.decide', $step), ['decision' => 'APPROVED', 'note' => 'Synthetic approval'])->assertRedirect(route('procurement.approvals'));
        $this->assertSame('APPROVED', $step->fresh()->status);
        $this->assertSame('APPROVED', $requisition->fresh()->status);
    }
}
