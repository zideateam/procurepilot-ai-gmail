<?php

return [
    'api_key' => env('OPENAI_API_KEY'),
    'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    'model' => env('OPENAI_MODEL', 'gpt-4.1-mini-2025-04-14'),
    'timeout_seconds' => (int) env('OPENAI_TIMEOUT_SECONDS', 25),
    'retry_times' => (int) env('OPENAI_RETRY_TIMES', 2),
    'max_output_tokens' => (int) env('OPENAI_MAX_OUTPUT_TOKENS', 1800),
    'max_input_characters' => (int) env('OPENAI_MAX_INPUT_CHARACTERS', 30000),
];
