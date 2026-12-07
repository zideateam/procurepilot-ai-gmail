<?php

namespace Tests\Unit;

use App\Support\SafeStructuredLogger;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SafeStructuredLoggerTest extends TestCase
{
    public function test_it_hashes_message_ids_and_removes_secret_or_raw_content(): void
    {
        Log::spy();
        SafeStructuredLogger::event('workflow', 'completed', [
            'gmail_message_id' => 'synthetic-message',
            'access_token' => 'secret',
            'raw_email_body' => 'private email',
            'request_id' => 'synthetic-request',
        ]);

        Log::shouldHaveReceived('info')->once()->withArgs(function ($message, $context) {
            return $message === 'procurepilot_event'
                && $context['gmail_message_id_hash'] === hash('sha256', 'synthetic-message')
                && ! isset($context['access_token'], $context['raw_email_body']);
        });
    }
}
