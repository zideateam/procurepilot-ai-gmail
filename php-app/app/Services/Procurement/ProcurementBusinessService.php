<?php

namespace App\Services\Procurement;

use App\Models\ApprovalStep;
use App\Models\AuditEvent;
use App\Models\Budget;
use App\Models\Category;
use App\Models\LineItem;
use App\Models\Requisition;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcurementBusinessService
{
    public const QUOTATION_POLICY_VERSION = 'POL-QUOTES:1.0';

    /** @return list<Supplier> */
    public function suppliers(User $actor, string $query = ''): array
    {
        $this->authorize($actor, $actor->organization_id, ['requester', 'procurement_reviewer', 'finance_approver', 'administrator']);

        return Supplier::forOrganization($actor->organization_id)
            ->where('is_active', true)
            ->when($query !== '', fn ($builder) => $builder->where('name', 'like', "%{$query}%"))
            ->orderBy('name')->limit(25)->get()->all();
    }

    /** @return array{available_cents:int,allocated_cents:int,committed_cents:int} */
    public function availableBudget(User $actor, int $categoryId, string $department, string $fiscalPeriod): array
    {
        $this->authorize($actor, $actor->organization_id, ['requester', 'procurement_reviewer', 'finance_approver', 'administrator']);
        $budget = Budget::forOrganization($actor->organization_id)->where('category_id', $categoryId)
            ->where('department', $department)->where('fiscal_period', $fiscalPeriod)->first();
        if (! $budget) {
            throw new BusinessRuleViolation('budget_not_found', 'No budget exists for this tenant, category, department, and period.', 404);
        }
        $allocated = $this->cents($budget->allocated_amount);
        $committed = $this->cents($budget->committed_amount);

        return ['available_cents' => $allocated - $committed, 'allocated_cents' => $allocated, 'committed_cents' => $committed];
    }

    /** @return list<Requisition> */
    public function possibleDuplicates(User $actor, string $department, int $totalCents, string $currency): array
    {
        $this->authorize($actor, $actor->organization_id, ['requester', 'procurement_reviewer', 'finance_approver', 'administrator']);

        return Requisition::forOrganization($actor->organization_id)->where('department', $department)
            ->where('currency', $currency)->whereIn('status', ['DRAFT', 'SUBMITTED', 'NEEDS_REVIEW'])
            ->where('estimated_total', number_format($totalCents / 100, 2, '.', ''))->latest()->limit(10)->get()->all();
    }

    /** @return array{average_unit_cents:?int,variance_percent:?float,sample_count:int} */
    public function historicalPriceVariance(User $actor, string $description, int $unitCents): array
    {
        $this->authorize($actor, $actor->organization_id, ['procurement_reviewer', 'finance_approver', 'administrator']);
        $values = LineItem::query()->join('requisitions', 'requisitions.id', '=', 'line_items.requisition_id')
            ->where('requisitions.organization_id', $actor->organization_id)->where('line_items.description', $description)
            ->whereNotNull('line_items.unit_amount')->pluck('line_items.unit_amount')->map(fn ($value) => $this->cents($value));
        if ($values->isEmpty()) {
            return ['average_unit_cents' => null, 'variance_percent' => null, 'sample_count' => 0];
        }
        $average = (int) round($values->avg());
        $variance = $average === 0 ? null : round((($unitCents - $average) / $average) * 100, 2);

        return ['average_unit_cents' => $average, 'variance_percent' => $variance, 'sample_count' => $values->count()];
    }

    public function createDraft(User $actor, array $data): Requisition
    {
        $this->authorize($actor, (int) $data['organization_id'], ['requester', 'procurement_reviewer', 'administrator']);
        $this->assertTenantReferences($actor->organization_id, $data);
        $lines = $this->validatedLines($data['items']);
        $total = array_sum(array_column($lines, 'line_total_cents'));
        if (isset($data['estimated_total']) && $this->cents($data['estimated_total']) !== $total) {
            throw new BusinessRuleViolation('deterministic_total_mismatch', 'The supplied total does not equal the line-item total.');
        }

        try {
            return DB::transaction(function () use ($actor, $data, $lines, $total) {
                $existing = Requisition::where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
                if ($existing) {
                    $this->authorize($actor, $existing->organization_id, ['requester', 'procurement_reviewer', 'administrator']);

                    return $existing;
                }
                $requisition = Requisition::create([
                    'organization_id' => $actor->organization_id, 'requester_user_id' => $actor->id,
                    'supplier_id' => $data['supplier_id'] ?? null, 'category_id' => $data['category_id'],
                    'reference' => 'REQ-'.Str::upper(Str::random(10)), 'department' => $data['department'],
                    'status' => 'DRAFT', 'estimated_total' => number_format($total / 100, 2, '.', ''),
                    'currency' => $data['currency'], 'human_review_required' => true,
                    'idempotency_key' => $data['idempotency_key'], 'policy_version' => self::QUOTATION_POLICY_VERSION,
                ]);
                foreach ($lines as $line) {
                    $requisition->lineItems()->create($line + ['currency' => $data['currency']]);
                }
                $this->audit($requisition, $actor, 'requisition.draft_created', ['total_cents' => $total]);

                return $requisition->load('lineItems');
            });
        } catch (QueryException $exception) {
            $existing = Requisition::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
            throw new BusinessToolsUnavailable;
        }
    }

    public function updateDraft(User $actor, Requisition $requisition, array $data): Requisition
    {
        $this->authorize($actor, $requisition->organization_id, ['requester', 'procurement_reviewer', 'administrator']);
        $this->assertTenantReferences($actor->organization_id, $data);
        if ($requisition->status !== 'DRAFT') {
            throw new BusinessRuleViolation('draft_not_editable', 'Only draft requisitions can be edited.');
        }

        return DB::transaction(function () use ($actor, $requisition, $data) {
            $lines = $this->validatedLines($data['items']);
            $total = array_sum(array_column($lines, 'line_total_cents'));
            $requisition->update(['department' => $data['department'], 'supplier_id' => $data['supplier_id'] ?? null, 'category_id' => $data['category_id'], 'currency' => $data['currency'], 'estimated_total' => number_format($total / 100, 2, '.', '')]);
            $requisition->lineItems()->delete();
            foreach ($lines as $line) {
                $requisition->lineItems()->create($line + ['currency' => $data['currency']]);
            }
            $this->audit($requisition, $actor, 'requisition.draft_updated', ['total_cents' => $total]);

            return $requisition->fresh(['lineItems']);
        });
    }

    public function submit(User $actor, Requisition $requisition, array $quotationReferences, string $fiscalPeriod): Requisition
    {
        $this->authorize($actor, $requisition->organization_id, ['requester', 'procurement_reviewer', 'administrator']);
        if ($requisition->status !== 'DRAFT') {
            throw new BusinessRuleViolation('requisition_not_submittable', 'Only a draft can be submitted.');
        }
        $total = $this->cents($requisition->estimated_total);
        $minimum = $total > 30000000 ? 3 : ($total >= 5000000 ? 2 : 0);
        if (count(array_unique($quotationReferences)) < $minimum) {
            throw new BusinessRuleViolation('insufficient_quotations', "This policy version requires {$minimum} distinct quotations.");
        }
        $budget = $this->availableBudget($actor, $requisition->category_id, $requisition->department, $fiscalPeriod);
        if ($budget['available_cents'] < $total) {
            DB::transaction(function () use ($actor, $requisition, $budget, $total) {
                $requisition->update(['status' => 'BLOCKED', 'human_review_required' => true]);
                $this->audit($requisition, $actor, 'requisition.blocked_insufficient_budget', ['available_cents' => $budget['available_cents'], 'requested_cents' => $total]);
            });
            throw new BusinessRuleViolation('insufficient_budget', 'Available budget is lower than the deterministic requisition total.');
        }

        return DB::transaction(function () use ($actor, $requisition, $quotationReferences, $fiscalPeriod, $total) {
            Budget::forOrganization($requisition->organization_id)->where('category_id', $requisition->category_id)->where('department', $requisition->department)->where('fiscal_period', $fiscalPeriod)->lockForUpdate()->increment('committed_amount', $total / 100);
            $requisition->update(['status' => 'SUBMITTED', 'human_review_required' => true]);
            ApprovalStep::firstOrCreate(['requisition_id' => $requisition->id, 'step_order' => 1], ['required_role' => 'finance_approver', 'status' => 'PENDING']);
            $this->audit($requisition, $actor, 'requisition.submitted', ['quotation_count' => count(array_unique($quotationReferences)), 'policy_version' => self::QUOTATION_POLICY_VERSION]);

            return $requisition->fresh(['approvalSteps']);
        });
    }

    /** @return array{status:string,approval_steps:mixed} */
    public function approvalStatus(User $actor, Requisition $requisition): array
    {
        $this->authorize($actor, $requisition->organization_id, ['requester', 'procurement_reviewer', 'finance_approver', 'administrator']);

        return ['status' => $requisition->status, 'approval_steps' => $requisition->approvalSteps()->orderBy('step_order')->get()];
    }

    private function authorize(User $actor, int $organizationId, array $roles): void
    {
        if ($actor->organization_id !== $organizationId || ! collect($roles)->contains(fn ($role) => $actor->hasRole($role))) {
            throw new AuthorizationException('The actor is not authorized for this tenant or business action.');
        }
    }

    private function assertTenantReferences(int $organizationId, array $data): void
    {
        if (! Category::forOrganization($organizationId)->whereKey($data['category_id'])->exists()) {
            throw new BusinessRuleViolation('category_not_found', 'The category is not available to this tenant.', 404);
        }
        if (isset($data['supplier_id']) && ! Supplier::forOrganization($organizationId)->whereKey($data['supplier_id'])->where('is_active', true)->exists()) {
            throw new BusinessRuleViolation('supplier_not_found', 'The supplier is not available to this tenant.', 404);
        }
    }

    /** @return list<array{description:string,quantity:string,unit_amount:string,line_total:string,line_total_cents:int,source_provenance:array}> */
    private function validatedLines(array $items): array
    {
        if ($items === []) {
            throw new BusinessRuleViolation('line_items_required', 'At least one line item is required.');
        }

        return array_map(function (array $item): array {
            $quantity = $this->cents($item['quantity']);
            $unit = $this->cents($item['unit_amount']);
            $product = $quantity * $unit;
            if ($product % 100 !== 0) {
                throw new BusinessRuleViolation('precision_not_supported', 'Quantity and unit amount must produce a whole cent total.');
            }
            $total = intdiv($product, 100);
            if (isset($item['line_total']) && $this->cents($item['line_total']) !== $total) {
                throw new BusinessRuleViolation('line_total_mismatch', 'A supplied line total does not equal quantity multiplied by unit amount.');
            }

            return ['description' => $item['description'], 'quantity' => number_format($quantity / 100, 2, '.', ''), 'unit_amount' => number_format($unit / 100, 2, '.', ''), 'line_total' => number_format($total / 100, 2, '.', ''), 'line_total_cents' => $total, 'source_provenance' => $item['source_provenance'] ?? []];
        }, $items);
    }

    private function cents(mixed $value): int
    {
        if (! preg_match('/^\\d+(?:\\.\\d{1,2})?$/', (string) $value)) {
            throw new BusinessRuleViolation('invalid_money', 'Amounts must be non-negative values with at most two decimals.');
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function audit(Requisition $requisition, User $actor, string $event, array $metadata): void
    {
        AuditEvent::create(['organization_id' => $requisition->organization_id, 'actor_user_id' => $actor->id, 'event_type' => $event, 'auditable_type' => Requisition::class, 'auditable_id' => $requisition->id, 'metadata' => $metadata, 'occurred_at' => now()]);
    }
}
