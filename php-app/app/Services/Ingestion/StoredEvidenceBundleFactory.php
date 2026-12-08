<?php

namespace App\Services\Ingestion;

use App\Models\GmailMessage;
use App\Services\Extraction\ExtractionValidationException;

class StoredEvidenceBundleFactory
{
    /** @return array<string, mixed> */
    public function make(GmailMessage $message): array
    {
        $evidence = $message->parts()->orderBy('id')->get()->map(function ($part): array {
            $source = is_array($part->source_metadata) ? $part->source_metadata : [];
            $kind = (string) ($source['kind'] ?? $part->mime_type);
            unset($source['kind']);

            return ['kind' => $kind, 'text' => (string) $part->sanitized_text, 'source' => $source];
        })->filter(fn (array $entry): bool => $entry['text'] !== '' && $entry['source'] !== [])->values()->all();

        if ($evidence === []) {
            throw new ExtractionValidationException('No stored safe evidence is available.');
        }

        return ['schema_version' => '1.0', 'evidence' => $evidence];
    }
}
