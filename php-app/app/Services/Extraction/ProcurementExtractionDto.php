<?php

namespace App\Services\Extraction;

class ProcurementExtractionDto
{
    public const INTENTS = ['PROCUREMENT_REQUEST', 'NON_PROCUREMENT', 'NEEDS_REVIEW'];

    /** @param array<string, mixed> $fields @param array<int, array<string, mixed>> $conflicts @param array<int, string> $missingFields */
    public function __construct(public readonly string $intent, public readonly array $fields, public readonly array $conflicts, public readonly array $missingFields) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $intent = $data['intent'] ?? null;
        if (! is_string($intent) || ! in_array($intent, self::INTENTS, true)) {
            throw new ExtractionValidationException('Extraction intent is invalid.');
        }
        $fields = $data['fields'] ?? [];
        $conflicts = $data['conflicts'] ?? [];
        $missing = $data['missing_fields'] ?? [];
        if (! is_array($fields) || ! is_array($conflicts) || ! is_array($missing)) {
            throw new ExtractionValidationException('Extraction response has an invalid shape.');
        }
        foreach ($fields as $name => $field) {
            if (! is_string($name) || ! is_array($field) || ! array_key_exists('value', $field) || ! is_array($field['sources'] ?? null)) {
                throw new ExtractionValidationException('Extraction field is missing value or sources.');
            }
            foreach ($field['sources'] as $source) {
                if (! is_array($source) || empty($source['gmail_message_id']) || empty($source['mime_part'])) {
                    throw new ExtractionValidationException('Extraction field source is invalid.');
                }
            }
        }

        return new self($intent, $fields, array_values($conflicts), array_values(array_filter($missing, 'is_string')));
    }

    public function requiresReview(): bool
    {
        if ($this->intent === 'NEEDS_REVIEW' || $this->conflicts !== [] || $this->missingFields !== []) {
            return true;
        }
        if ($this->intent !== 'PROCUREMENT_REQUEST') {
            return false;
        }

        foreach (['items', 'total', 'currency', 'supplier'] as $requiredField) {
            $value = $this->fields[$requiredField]['value'] ?? null;
            if ($value === null || $value === '' || $value === []) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    public function fieldsWithIntent(): array
    {
        return ['intent' => $this->intent, 'fields' => $this->fields, 'missing_fields' => $this->missingFields];
    }
}
