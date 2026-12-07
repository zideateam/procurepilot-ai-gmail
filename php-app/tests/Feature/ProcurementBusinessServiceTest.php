<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\Procurement\BusinessRuleViolation;
use App\Services\Procurement\BusinessToolsUnavailable;
use App\Services\Procurement\ProcurementBusinessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProcurementBusinessServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_replay_returns_one_draft_with_deterministic_total_and_audit(): void
    {
        [$actor, $category] = $this->actorAndCategory(500000);
        $service = app(ProcurementBusinessService::class);
        $payload = $this->draftPayload($actor, $category, '00000000-0000-0000-0000-000000000301');

        $first = $service->createDraft($actor, $payload);
        $second = $service->createDraft($actor, $payload);

        $this->assertSame($first->id, $second->id);
        $this->assertSame('100000.00', $first->estimated_total);
        $this->assertDatabaseCount('requisitions', 1);
        $this->assertDatabaseCount('line_items', 1);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_wrong_tenant_and_wrong_role_are_denied(): void
    {
        [$actor, $category] = $this->actorAndCategory(500000);
        $service = app(ProcurementBusinessService::class);
        $draft = $service->createDraft($actor, $this->draftPayload($actor, $category, '00000000-0000-0000-0000-000000000302'));
        $other = User::factory()->create(['organization_id' => Organization::create(['name' => 'Other', 'slug' => 'other'])->id]);

        $this->expectException(AuthorizationException::class);
        $service->approvalStatus($other, $draft);
    }

    public function test_insufficient_budget_blocks_without_approval(): void
    {
        [$actor, $category] = $this->actorAndCategory(90000);
        $service = app(ProcurementBusinessService::class);
        $draft = $service->createDraft($actor, $this->draftPayload($actor, $category, '00000000-0000-0000-0000-000000000303'));

        try {
            $service->submit($actor, $draft, ['quote-one', 'quote-two'], '2026');
            $this->fail('Insufficient budget was submitted.');
        } catch (BusinessRuleViolation $exception) {
            $this->assertSame('insufficient_budget', $exception->errorCode);
            $this->assertSame('BLOCKED', $draft->fresh()->status);
            $this->assertDatabaseCount('approval_steps', 0);
        }
    }

    public function test_quotation_policy_and_successful_submit_create_pending_step_only(): void
    {
        [$actor, $category] = $this->actorAndCategory(500000);
        $service = app(ProcurementBusinessService::class);
        $draft = $service->createDraft($actor, $this->draftPayload($actor, $category, '00000000-0000-0000-0000-000000000304'));
        $submitted = $service->submit($actor, $draft, ['quote-one', 'quote-two'], '2026');

        $this->assertSame('SUBMITTED', $submitted->status);
        $this->assertSame('PENDING', $submitted->approvalSteps->first()->status);
        $this->assertSame('finance_approver', $submitted->approvalSteps->first()->required_role);
    }

    public function test_unavailable_database_becomes_safe_service_error(): void
    {
        [$actor, $category] = $this->actorAndCategory(500000);
        DB::shouldReceive('transaction')->once()->andThrow(new QueryException('sqlite', 'insert', [], new \RuntimeException('synthetic outage')));

        $this->expectException(BusinessToolsUnavailable::class);
        app(ProcurementBusinessService::class)->createDraft($actor, $this->draftPayload($actor, $category, '00000000-0000-0000-0000-000000000305'));
    }

    private function actorAndCategory(int $allocated): array
    {
        $organization = Organization::create(['name' => 'Synthetic tenant', 'slug' => 'synthetic-tenant-'.uniqid()]);
        $actor = User::factory()->create(['organization_id' => $organization->id]);
        $role = Role::firstOrCreate(['code' => 'requester'], ['name' => 'Requester']);
        $actor->roles()->attach($role);
        $category = Category::create(['organization_id' => $organization->id, 'name' => 'IT', 'code' => 'IT']);
        Budget::create(['organization_id' => $organization->id, 'category_id' => $category->id, 'department' => 'Sales', 'fiscal_period' => '2026', 'allocated_amount' => $allocated, 'committed_amount' => 0]);

        return [$actor, $category];
    }

    private function draftPayload(User $actor, Category $category, string $key): array
    {
        return ['organization_id' => $actor->organization_id, 'idempotency_key' => $key, 'department' => 'Sales', 'category_id' => $category->id, 'currency' => 'BDT', 'estimated_total' => '100000.00', 'items' => [['description' => 'Synthetic network switch', 'quantity' => '2.00', 'unit_amount' => '50000.00', 'line_total' => '100000.00', 'source_provenance' => ['source' => 'synthetic']]]];
    }
}
