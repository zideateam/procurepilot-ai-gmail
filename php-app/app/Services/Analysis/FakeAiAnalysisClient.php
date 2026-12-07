<?php

namespace App\Services\Analysis;

class FakeAiAnalysisClient implements AiAnalysisClient
{
    public function analyze(array $payload): array
    {
        return [
            'request_id' => $payload['request_id'],
            'status' => 'analysis_completed',
            'classification' => [
                'category' => 'IT Equipment',
                'model_version' => 'phase07-synthetic-v1',
                'confidence' => 0.25,
                'needs_review' => true,
            ],
            'policy_citations' => [['source_id' => 'POL-QUOTES', 'section_id' => 'POL-QUOTES-2']],
        ];
    }
}
