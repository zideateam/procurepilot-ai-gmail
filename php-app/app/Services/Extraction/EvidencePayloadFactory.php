<?php

namespace App\Services\Extraction;

class EvidencePayloadFactory
{
    /** @param array<string, mixed> $bundle @return array<string, mixed> */
    public function make(array $bundle): array
    {
        if (($bundle['schema_version'] ?? null) !== '1.0' || ! is_array($bundle['evidence'] ?? null)) {
            throw new ExtractionValidationException('EvidenceBundle is invalid.');
        }
        $remaining = max(1, config('openai.max_input_characters'));
        $evidence = [];
        foreach (array_slice($bundle['evidence'], 0, 50) as $entry) {
            if (! is_array($entry) || ! is_string($entry['text'] ?? null) || ! is_array($entry['source'] ?? null)) {
                continue;
            }
            $text = mb_strcut($entry['text'], 0, $remaining, 'UTF-8');
            if ($text === '') {
                continue;
            }
            $remaining -= mb_strlen($text, 'UTF-8');
            $evidence[] = ['kind' => (string) ($entry['kind'] ?? 'unknown'), 'text' => $text, 'source' => $this->source($entry['source'])];
            if ($remaining <= 0) {
                break;
            }
        }
        if ($evidence === []) {
            throw new ExtractionValidationException('EvidenceBundle contains no usable evidence.');
        }

        return ['schema_version' => '1.0', 'evidence' => $evidence];
    }

    /** @param array<string, mixed> $source @return array<string, string> */
    private function source(array $source): array
    {
        return array_filter([
            'gmail_message_id' => isset($source['gmail_message_id']) ? (string) $source['gmail_message_id'] : null,
            'mime_part' => isset($source['mime_part']) ? (string) $source['mime_part'] : null,
            'filename' => isset($source['filename']) ? (string) $source['filename'] : null,
            'sha256' => isset($source['sha256']) ? (string) $source['sha256'] : null,
            'pdf_page' => isset($source['pdf_page']) ? (string) $source['pdf_page'] : null,
            'excel_sheet' => isset($source['excel_sheet']) ? (string) $source['excel_sheet'] : null,
            'excel_cell' => isset($source['excel_cell']) ? (string) $source['excel_cell'] : null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
