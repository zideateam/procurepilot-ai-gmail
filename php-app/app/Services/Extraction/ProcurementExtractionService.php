<?php

namespace App\Services\Extraction;

use App\Models\ExtractionResult;
use App\Models\GmailMessage;

class ProcurementExtractionService
{
    public function __construct(private ExtractionClient $client, private EvidencePayloadFactory $payloads) {}

    /** @param array<string, mixed> $bundle */
    public function extract(GmailMessage $message, array $bundle): ExtractionResult
    {
        try {
            $dto = ProcurementExtractionDto::fromArray($this->client->extract($this->payloads->make($bundle)));
        } catch (ExtractionValidationException $exception) {
            return $this->review($message, $exception->safeCode);
        }
        if (! $this->hasVerifiedProvenance($dto, $bundle)) {
            return $this->review($message, 'UNVERIFIED_SOURCE_PROVENANCE');
        }
        if ($dto->intent === 'NON_PROCUREMENT') {
            return $this->save($message, 'IGNORED', $dto, [], false);
        }
        $conflicts = array_merge($dto->conflicts, $this->arithmeticConflicts($dto->fields));
        if ($dto->requiresReview() || $conflicts !== []) {
            return $this->save($message, 'NEEDS_REVIEW', $dto, $conflicts, true);
        }

        return $this->save($message, 'READY_FOR_CHECKS', $dto, [], true);
    }

    private function review(GmailMessage $message, string $reason): ExtractionResult
    {
        return ExtractionResult::updateOrCreate(['gmail_message_id' => $message->id], ['status' => 'NEEDS_REVIEW', 'extracted_fields' => null, 'field_provenance' => null, 'conflicts' => [['code' => $reason]], 'human_review_required' => true]);
    }

    /** @param array<string, mixed> $fields @param array<int, array<string, mixed>> $conflicts */
    private function save(GmailMessage $message, string $status, ProcurementExtractionDto $dto, array $conflicts, bool $review): ExtractionResult
    {
        $provenance = [];
        foreach ($dto->fields as $field => $value) {
            $provenance[$field] = $value['sources'];
        }

        return ExtractionResult::updateOrCreate(['gmail_message_id' => $message->id], ['status' => $status, 'extracted_fields' => $dto->fieldsWithIntent(), 'field_provenance' => $provenance, 'conflicts' => $conflicts, 'human_review_required' => $review]);
    }

    /** @param array<string, mixed> $bundle */
    private function hasVerifiedProvenance(ProcurementExtractionDto $dto, array $bundle): bool
    {
        $allowedSources = [];
        foreach ($bundle['evidence'] ?? [] as $evidence) {
            if (is_array($evidence) && is_array($evidence['source'] ?? null)) {
                $allowedSources[] = $this->sourceFingerprint($evidence['source']);
            }
        }
        foreach ($dto->fields as $field) {
            if (! is_array($field)) {
                return false;
            }
            if (($field['value'] ?? null) !== null && ($field['value'] ?? null) !== '' && ($field['sources'] ?? []) === []) {
                return false;
            }
            foreach ($field['sources'] ?? [] as $source) {
                if (! is_array($source) || ! in_array($this->sourceFingerprint($source), $allowedSources, true)) {
                    return false;
                }
            }
        }
        foreach ($dto->conflicts as $conflict) {
            if (! is_array($conflict)) {
                return false;
            }
            foreach ($conflict['sources'] ?? [] as $source) {
                if (! is_array($source) || ! in_array($this->sourceFingerprint($source), $allowedSources, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param array<string, mixed> $source */
    private function sourceFingerprint(array $source): string
    {
        $normalized = array_filter($source, static fn ($value): bool => $value !== null && $value !== '');
        ksort($normalized);

        return json_encode($normalized, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $fields @return array<int, array<string, mixed>> */
    private function arithmeticConflicts(array $fields): array
    {
        $items = $fields['items']['value'] ?? null;
        $total = $fields['total']['value'] ?? null;
        if (! is_array($items) || ! is_numeric($total)) {
            return [];
        }
        $sum = '0.00';
        foreach ($items as $item) {
            if (! is_array($item) || ! is_numeric($item['quantity'] ?? null) || ! is_numeric($item['unit_price'] ?? null)) {
                return [['code' => 'ITEM_ARITHMETIC_INCOMPLETE']];
            }
            $line = bcmul((string) $item['quantity'], (string) $item['unit_price'], 2);
            $sum = bcadd($sum, $line, 2);
        }

        return bccomp($sum, (string) $total, 2) === 0 ? [] : [['code' => 'TOTAL_ARITHMETIC_MISMATCH', 'expected_total' => $sum, 'reported_total' => (string) $total]];
    }
}
