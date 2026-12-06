<?php

namespace App\Services\Ingestion;

use InvalidArgumentException;

class EvidenceBundleValidator
{
    /** @param array<string, mixed> $bundle */
    public function validate(array $bundle): array
    {
        foreach (['schema_version', 'source', 'body', 'evidence', 'rejections', 'warnings'] as $key) {
            if (! array_key_exists($key, $bundle)) {
                throw new InvalidArgumentException("EvidenceBundle is missing {$key}.");
            }
        }
        if ($bundle['schema_version'] !== '1.0' || ! is_array($bundle['source']) || ! is_array($bundle['body']) || ! is_array($bundle['evidence']) || ! is_array($bundle['rejections']) || ! is_array($bundle['warnings'])) {
            throw new InvalidArgumentException('EvidenceBundle has an invalid shape.');
        }
        foreach ($bundle['evidence'] as $evidence) {
            if (! is_array($evidence) || empty($evidence['kind']) || empty($evidence['text']) || ! isset($evidence['source']) || ! is_array($evidence['source'])) {
                throw new InvalidArgumentException('Evidence entry has an invalid shape.');
            }
        }

        return $bundle;
    }
}
