<?php

namespace Tests\Feature;

use App\Models\ApprovalStep;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\Organization;
use App\Models\Requisition;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalDecisionService;
use Database\Seeders\ProcurePilotDemoSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProcurementDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_migrations_create_required_tables(): void
    {
        foreach (['organizations', 'roles', 'gmail_connections', 'gmail_sync_runs', 'gmail_messages', 'gmail_message_parts', 'attachment_metadata', 'ingestion_jobs', 'processing_errors', 'extraction_results', 'suppliers', 'categories', 'budgets', 'requisitions', 'line_items', 'approval_steps', 'audit_events'] as $table) {
            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table), "$table is missing");
        }
    }

    public function test_tenant_scope_and_encrypted_refresh_token_do_not_leak(): void
    {
        [$northwind, $northwindUser] = $this->tenant('northwind');
        [$contoso, $contosoUser] = $this->tenant('contoso');
        $northwindConnection = GmailConnection::create(['organization_id' => $northwind->id, 'owner_user_id' => $northwindUser->id, 'gmail_account_email' => 'northwind@example.test', 'label_id' => 'Label_Northwind', 'refresh_token' => 'synthetic-secret']);
        GmailConnection::create(['organization_id' => $contoso->id, 'owner_user_id' => $contosoUser->id, 'gmail_account_email' => 'contoso@example.test', 'label_id' => 'Label_Contoso']);

        $this->assertCount(1, GmailConnection::forOrganization($northwind)->get());
        $this->assertSame('synthetic-secret', $northwindConnection->refresh_token);
        $this->assertNotSame('synthetic-secret', DB::table('gmail_connections')->whereKey($northwindConnection->id)->value('refresh_token'));
    }

    public function test_unique_gmail_id_makes_replay_idempotency_violation_visible(): void
    {
        [$organization, $user] = $this->tenant('northwind');
        $connection = GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $user->id, 'gmail_account_email' => 'owner@example.test']);
        GmailMessage::create(['gmail_connection_id' => $connection->id, 'gmail_message_id' => 'synthetic-gmail-001']);

        $this->expectException(QueryException::class);
        GmailMessage::create(['gmail_connection_id' => $connection->id, 'gmail_message_id' => 'synthetic-gmail-001']);
    }

    public function test_message_transition_rules_reject_invalid_shortcuts(): void
    {
        [$organization, $user] = $this->tenant('northwind');
        $connection = GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $user->id, 'gmail_account_email' => 'owner@example.test']);
        $message = GmailMessage::create(['gmail_connection_id' => $connection->id, 'gmail_message_id' => 'synthetic-gmail-002']);
        $message->transitionTo('FETCHED');
        $this->assertSame('FETCHED', $message->status);

        $this->expectException(DomainException::class);
        $message->transitionTo('DRAFT_CREATED');
    }

    public function test_wrong_role_and_cross_tenant_cannot_approve(): void
    {
        [$organization, $requester] = $this->tenant('northwind');
        [, $otherTenantApprover] = $this->tenant('contoso');
        $reviewer = $this->userWithRole($organization, 'procurement_reviewer');
        $financeApprover = $this->userWithRole($organization, 'finance_approver');
        $category = Category::create(['organization_id' => $organization->id, 'name' => 'IT Equipment', 'code' => 'IT']);
        $requisition = Requisition::create(['organization_id' => $organization->id, 'requester_user_id' => $requester->id, 'category_id' => $category->id, 'reference' => 'REQ-'.Str::upper(Str::random(8)), 'department' => 'Sales']);
        $step = ApprovalStep::create(['requisition_id' => $requisition->id, 'required_role' => 'finance_approver', 'step_order' => 1]);
        $service = app(ApprovalDecisionService::class);

        foreach ([$reviewer, $otherTenantApprover] as $unauthorizedActor) {
            try {
                $service->approve($step->fresh(), $unauthorizedActor);
                $this->fail('Unauthorized approval was accepted.');
            } catch (AuthorizationException) {
                $this->assertSame('PENDING', $step->fresh()->status);
            }
        }
        $service->approve($step->fresh(), $financeApprover, 'Synthetic approval only');
        $this->assertSame('APPROVED', $step->fresh()->status);
        $this->assertSame(1, AuditEvent::count());
    }

    public function test_synthetic_demo_seeder_creates_two_isolated_tenants_and_budgets(): void
    {
        $this->seed(ProcurePilotDemoSeeder::class);

        $this->assertSame(2, Organization::count());
        $this->assertSame(2, DB::table('budgets')->count());
        $this->assertCount(2, User::whereHas('organization', fn ($query) => $query->where('slug', 'northwind-demo'))->get());
    }

    private function tenant(string $slug): array
    {
        $organization = Organization::create(['name' => ucfirst($slug), 'slug' => $slug]);

        return [$organization, User::factory()->create(['organization_id' => $organization->id])];
    }

    private function userWithRole(Organization $organization, string $code): User
    {
        $role = Role::firstOrCreate(['code' => $code], ['name' => str_replace('_', ' ', $code)]);
        $user = User::factory()->create(['organization_id' => $organization->id]);
        $user->roles()->attach($role);

        return $user;
    }
}
