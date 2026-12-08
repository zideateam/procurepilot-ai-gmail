<?php

namespace Tests\Feature;

use App\Models\ApprovalStep;
use App\Models\Budget;
use App\Models\Category;
use App\Models\ExtractionResult;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\Organization;
use App\Models\Requisition;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_authorized_reviewer_can_confirm_reviewed_email_into_one_draft_only(): void
    {
        [$reviewer, $message] = $this->reviewedMessage('procurement_reviewer');

        $this->actingAs($reviewer)->post(route('procurement.messages.create-draft', $message), ['confirmed' => '1'])->assertRedirect();
        $draft = Requisition::sole();
        $this->assertSame('DRAFT', $draft->status);
        $this->assertSame($message->id, $draft->gmail_message_id);
        $this->assertSame('240000.00', $draft->estimated_total);
        $this->assertSame('DRAFT_CREATED', $message->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'requisition.draft_created_from_reviewed_email', 'auditable_id' => $draft->id]);

        $this->actingAs($reviewer)->post(route('procurement.messages.create-draft', $message), ['confirmed' => '1'])->assertRedirect();
        $this->assertDatabaseCount('requisitions', 1);
    }

    public function test_finance_approver_cannot_create_draft_from_reviewed_email(): void
    {
        [$approver, $message] = $this->reviewedMessage('finance_approver');

        $this->actingAs($approver)->post(route('procurement.messages.create-draft', $message), ['confirmed' => '1'])->assertForbidden();
        $this->assertDatabaseCount('requisitions', 0);
    }

    public function test_requisitions_index_is_tenant_scoped_and_available_from_navigation(): void
    {
        $first = Organization::create(['name' => 'First navigation', 'slug' => 'first-navigation']);
        $second = Organization::create(['name' => 'Second navigation', 'slug' => 'second-navigation']);
        $user = User::factory()->create(['organization_id' => $first->id]);
        $role = Role::firstOrCreate(['code' => 'requester'], ['name' => 'Requester']);
        $user->roles()->attach($role);
        $owner = User::factory()->create(['organization_id' => $second->id]);
        Requisition::create(['organization_id' => $first->id, 'requester_user_id' => $user->id, 'reference' => 'REQ-FIRST', 'department' => 'IT', 'status' => 'DRAFT', 'estimated_total' => '10.00', 'currency' => 'BDT', 'human_review_required' => true, 'idempotency_key' => '00000000-0000-0000-0000-000000000731']);
        Requisition::create(['organization_id' => $second->id, 'requester_user_id' => $owner->id, 'reference' => 'REQ-SECOND', 'department' => 'IT', 'status' => 'DRAFT', 'estimated_total' => '10.00', 'currency' => 'BDT', 'human_review_required' => true, 'idempotency_key' => '00000000-0000-0000-0000-000000000732']);

        $this->actingAs($user)->get(route('procurement.requisitions.index'))
            ->assertOk()
            ->assertSee('REQ-FIRST')
            ->assertDontSee('REQ-SECOND')
            ->assertSee('Imported inbox')
            ->assertSee('Requisitions')
            ->assertDontSee('Approval inbox');
    }

    public function test_finance_approver_sees_approval_navigation_and_review_page_uses_readable_analysis_cards(): void
    {
        [$approver, $message] = $this->reviewedMessage('finance_approver');

        $this->actingAs($approver)->get(route('procurement.messages.show', $message))
            ->assertOk()
            ->assertSee('Approval inbox')
            ->assertSee('Reviewed request details')
            ->assertSee('AI classification')
            ->assertSee('Policy guidance')
            ->assertDontSee('&quot;classification&quot;');
    }

    public function test_authorized_reviewer_can_submit_a_draft_after_budget_and_quotation_checks(): void
    {
        [$reviewer, $message] = $this->reviewedMessage('procurement_reviewer');
        $category = Category::forOrganization($reviewer->organization_id)->sole();
        Budget::create([
            'organization_id' => $reviewer->organization_id,
            'category_id' => $category->id,
            'department' => 'IT',
            'fiscal_period' => '2026',
            'allocated_amount' => '500000.00',
            'committed_amount' => '0.00',
        ]);
        $this->actingAs($reviewer)->post(route('procurement.messages.create-draft', $message), ['confirmed' => '1']);
        $draft = Requisition::sole();

        $this->actingAs($reviewer)->post(route('procurement.requisitions.submit', $draft), [
            'fiscal_period' => '2026',
            'quotation_references' => ['QT-SYNTHETIC-001', 'QT-SYNTHETIC-002', ''],
        ])->assertRedirect(route('procurement.requisitions.show', $draft));

        $this->assertSame('SUBMITTED', $draft->fresh()->status);
        $this->assertDatabaseHas('approval_steps', ['requisition_id' => $draft->id, 'required_role' => 'finance_approver', 'status' => 'PENDING']);
        $this->assertDatabaseHas('budgets', ['id' => Budget::sole()->id, 'committed_amount' => '240000.00']);
    }

    public function test_finance_approver_cannot_submit_a_draft(): void
    {
        [$reviewer, $message] = $this->reviewedMessage('procurement_reviewer');
        $this->actingAs($reviewer)->post(route('procurement.messages.create-draft', $message), ['confirmed' => '1']);
        $draft = Requisition::sole();
        $approver = User::factory()->create(['organization_id' => $reviewer->organization_id]);
        $role = Role::firstOrCreate(['code' => 'finance_approver'], ['name' => 'Finance approver']);
        $approver->roles()->attach($role);

        $this->actingAs($approver)->post(route('procurement.requisitions.submit', $draft), [
            'fiscal_period' => '2026',
            'quotation_references' => [],
        ])->assertForbidden();
    }

    /** @return array{0:User,1:GmailMessage} */
    private function reviewedMessage(string $roleCode): array
    {
        $organization = Organization::create(['name' => 'Draft Review', 'slug' => 'draft-review-'.uniqid()]);
        $role = Role::firstOrCreate(['code' => $roleCode], ['name' => $roleCode]);
        $user = User::factory()->create(['organization_id' => $organization->id]);
        $user->roles()->attach($role);
        Category::create(['organization_id' => $organization->id, 'name' => 'IT Equipment', 'code' => 'IT-EQUIPMENT']);
        $connection = GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $user->id, 'gmail_account_email' => 'draft-review@example.test', 'status' => 'CONNECTED']);
        $message = GmailMessage::create(['gmail_connection_id' => $connection->id, 'gmail_message_id' => 'draft-review-message-'.$roleCode, 'status' => 'READY_FOR_CHECKS']);
        IngestionJob::create(['gmail_message_id' => $message->id, 'idempotency_key' => (string) Str::uuid(), 'status' => 'DRAFT_OR_REVIEW', 'workflow_stage' => 'DRAFT_OR_REVIEW', 'analysis_result' => ['classification' => ['category' => 'IT Equipment']]]);
        ExtractionResult::create([
            'gmail_message_id' => $message->id,
            'status' => 'READY_FOR_CHECKS',
            'extracted_fields' => ['fields' => [
                'department' => ['value' => 'IT'],
                'supplier' => ['value' => 'Unmapped Supplier'],
                'currency' => ['value' => 'BDT'],
                'total' => ['value' => 'BDT 240,000'],
                'items' => ['value' => [['description' => 'Synthetic network switch', 'quantity' => '3', 'unit_price' => 'BDT 80,000']], 'sources' => [['gmail_message_id' => 'synthetic', 'mime_part' => 'body/plain']]],
            ]],
            'field_provenance' => [],
            'conflicts' => [],
            'human_review_required' => true,
        ]);

        return [$user, $message];
    }
}
