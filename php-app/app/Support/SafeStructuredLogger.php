<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class SafeStructuredLogger
{
    /** @param array<string, mixed> $context */
    public static function event(string $stage, string $status, array $context = []): void
    {
        $safe = collect($context)->except([
            'access_token', 'refresh_token', 'service_key', 'openai_api_key',
            'raw_email_body', 'attachment', 'attachment_bytes', 'sender_email',
        ])->all();
        if (isset($safe['gmail_message_id'])) {
            $safe['gmail_message_id_hash'] = hash('sha256', (string) $safe['gmail_message_id']);
            unset($safe['gmail_message_id']);
        }
        Log::info('procurepilot_event', ['stage' => $stage, 'status' => $status] + $safe);
    }
}
