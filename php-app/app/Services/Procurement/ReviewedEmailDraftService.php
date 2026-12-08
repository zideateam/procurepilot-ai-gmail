<?php

namespace App\Services\Procurement;

use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\ExtractionResult;
use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\Requisition;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewedEmailDraftService
{
    public function __construct(private readonly ProcurementBusinessService $business) {}

    public function create(User $actor, GmailMessage $message): Requisition
    {
        if ($message->connection->organization_id !== $actor->organization_id) {
            throw new BusinessRuleViolation('message_tenant_mismatch', 'This reviewed message belongs to another organization.', 404);
        }
        $existing = Requisition::where('gmail_message_id', $message->id)->first();
        if ($existing) {
            return $existing;
        }
        $ingestion = IngestionJob::where('gmail_message_id', $message->id)->first();
        $extraction = ExtractionResult::where('gmail_message_id', $message->id)->first();
        if ($ingestion?->workflow_stage !== 'DRAFT_OR_REVIEW' || $extraction?->status !== 'READY_FOR_CHECKS') {
            throw new BusinessRuleViolation('review_not_ready', 'Only a completed review-only workflow can create a draft.');
        }

        return DB::transaction(function () use ($actor, $message, $ingestion, $extraction): Requisition {
            $existing = Requisition::where('gmail_message_id', $message->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $data = $this->draftData($actor, $extraction, $ingestion);
            $requisition = $this->business->createDraft($actor, $data);
            $requisition->update(['gmail_message_id' => $message->id]);
            if ($message->status === 'READY_FOR_CHECKS') {
                $message->transitionTo('DRAFT_CREATED');
            }
            AuditEvent::create([
                'organization_id' => $actor->organization_id,
                'actor_user_id' => $actor->id,
                'event_type' => 'requisition.draft_created_from_reviewed_email',
                'auditable_type' => Requisition::class,
                'auditable_id' => $requisition->id,
                'metadata' => [
                    'gmail_message_record_id' => $message->id,
                    'ingestion_job_id' => $ingestion->id,
                    'extraction_status' => $extraction->status,
                ],
                'occurred_at' => now(),
            ]);

            return $requisition->fresh(['lineItems']);
        });
    }

    /** @return array<string, mixed> */
    private function draftData(User $actor, ExtractionResult $extraction, IngestionJob $ingestion): array
    {
        $fields = $extraction->extracted_fields['fields'] ?? null;
        $analysis = $ingestion->analysis_result['classification']['category'] ?? null;
        if (! is_array($fields) || ! is_string($analysis)) {
            throw new BusinessRuleViolation('reviewed_fields_missing', 'Reviewed extraction fields or the analysis category are unavailable.');
        }
        $currency = $this->currency($fields['currency']['value'] ?? null);
        $total = $this->decimal($fields['total']['value'] ?? null, $currency, true);
        $department = $this->text($fields['department']['value'] ?? null, 120);
        if ($currency === null || $total === null || $department === null) {
            throw new BusinessRuleViolation('reviewed_fields_invalid', 'Reviewed department, currency, or total cannot be safely converted into a draft.');
        }
        $category = Category::forOrganization($actor->organization_id)->where('name', $analysis)->first();
        if (! $category) {
            throw new BusinessRuleViolation('reviewed_category_unmapped', 'The ML category is not mapped to a tenant category.');
        }
        $supplierName = $this->text($fields['supplier']['value'] ?? null, 200);
        $supplierId = $supplierName === null ? null : Supplier::forOrganization($actor->organization_id)->where('is_active', true)->where('name', $supplierName)->value('id');
        $items = $this->items($fields['items']['value'] ?? null, $currency, $fields['items']['sources'] ?? []);

        return [
            'organization_id' => $actor->organization_id,
            'idempotency_key' => $ingestion->idempotency_key,
            'department' => $department,
            'supplier_id' => $supplierId,
            'category_id' => $category->id,
            'currency' => $currency,
            'estimated_total' => $total,
            'items' => $items,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function items(mixed $value, string $currency, mixed $sources): array
    {
        if (! is_array($value) || ! is_array($sources)) {
            throw new BusinessRuleViolation('reviewed_items_invalid', 'Reviewed line items are unavailable.');
        }
        $items = [];
        foreach ($value as $item) {
            $description = is_array($item) ? $this->text($item['description'] ?? null, 500) : null;
            $quantity = is_array($item) ? $this->decimal($item['quantity'] ?? null) : null;
            $unitAmount = is_array($item) ? $this->decimal($item['unit_price'] ?? null, $currency, true) : null;
            if ($description === null || $quantity === null || bccomp($quantity, '0', 2) !== 1 || $unitAmount === null) {
                throw new BusinessRuleViolation('reviewed_items_invalid', 'A reviewed line item cannot be safely converted into a draft.');
            }
            $items[] = [
                'description' => $description,
                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'source_provenance' => $sources,
            ];
        }
        if ($items === []) {
            throw new BusinessRuleViolation('reviewed_items_invalid', 'At least one reviewed line item is required.');
        }

        return $items;
    }

    private function currency(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Z]{3}$/', trim($value)) ? trim($value) : null;
    }

    private function decimal(mixed $value, ?string $currency = null, bool $allowCurrencyPrefix = false): ?string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }
        $normalized = trim((string) $value);
        if ($allowCurrencyPrefix && $currency !== null) {
            $normalized = preg_replace('/^'.preg_quote($currency, '/').'\s+/i', '', $normalized) ?? '';
        }
        $normalized = str_replace(',', '', $normalized);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return ltrim($whole, '0') === '' ? '0.'.str_pad($fraction, 2, '0') : ltrim($whole, '0').'.'.str_pad($fraction, 2, '0');
    }

    private function text(mixed $value, int $maximumLength): ?string
    {
        return is_string($value) && trim($value) !== '' && mb_strlen(trim($value)) <= $maximumLength ? trim($value) : null;
    }
}
