<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeProcurementJob;
use App\Models\ExtractionResult;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\Organization;
use App\Models\User;
use App\Services\Analysis\AiAnalysisClient;
use App\Services\Analysis\AnalysisResponseException;
use App\Services\Analysis\AnalysisTransientException;
use App\Services\Analysis\HttpAiAnalysisClient;
use App\Services\Workflow\ProcurementWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProcurementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_ready_extraction_calls_only_sanitized_fields_and_finishes_for_review(): void
    {
        $job = $this->readyJob();
        $client = new class implements AiAnalysisClient
        {
            public array $payload = [];

            public function analyze(array $payload): array
            {
                $this->payload = $payload;

                return [
                    'request_id' => $payload['request_id'],
                    'status' => 'analysis_completed',
                    'classification' => ['category' => 'IT Equipment', 'model_version' => 'synthetic-v1'],
                    'policy_citations' => [['source_id' => 'POL-QUOTES']],
                ];
            }
        };
        $this->app->instance(AiAnalysisClient::class, $client);

        $result = app(ProcurementWorkflowService::class)->process($job);

        $this->assertSame('DRAFT_OR_REVIEW', $result->status);
        $this->assertSame('DRAFT_OR_REVIEW', $result->workflow_stage);
        $this->assertSame($job->idempotency_key, $client->payload['request_id']);
        $this->assertArrayNotHasKey('raw_email_body', $client->payload);
        $this->assertArrayNotHasKey('oauth_token', $client->payload);
        $this->assertArrayNotHasKey('openai_api_key', $client->payload);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertSame('IT Equipment', $result->analysis_result['classification']['category']);
        $this->assertSame('POL-QUOTES', $result->analysis_result['policy_citations'][0]['source_id']);

        app(ProcurementWorkflowService::class)->process($result);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_not_ready_extraction_never_calls_analysis(): void
    {
        $job = $this->readyJob('NEEDS_REVIEW');
        $this->app->instance(AiAnalysisClient::class, new class implements AiAnalysisClient
        {
            public function analyze(array $payload): array
            {
                throw new \LogicException('Analysis must not be called.');
            }
        });

        $result = app(ProcurementWorkflowService::class)->process($job);

        $this->assertSame('NEEDS_REVIEW', $result->workflow_stage);
        $this->assertDatabaseHas('processing_errors', ['error_code' => 'extraction_not_ready', 'retryable' => false]);
    }

    public function test_currency_prefixed_numbers_are_normalized_before_analysis(): void
    {
        $job = $this->readyJob();
        $extraction = ExtractionResult::where('gmail_message_id', $job->gmail_message_id)->firstOrFail();
        $fields = $extraction->extracted_fields;
        $fields['fields']['total']['value'] = 'BDT 240,000';
        $fields['fields']['items']['value'][0]['quantity'] = '3';
        $fields['fields']['items']['value'][0]['unit_price'] = 'BDT 80,000';
        $extraction->update(['extracted_fields' => $fields]);
        $client = new class implements AiAnalysisClient
        {
            public array $payload = [];

            public function analyze(array $payload): array
            {
                $this->payload = $payload;

                return [
                    'request_id' => $payload['request_id'],
                    'status' => 'analysis_completed',
                    'classification' => ['category' => 'IT Equipment', 'model_version' => 'synthetic-v1'],
                    'policy_citations' => [],
                ];
            }
        };
        $this->app->instance(AiAnalysisClient::class, $client);

        app(ProcurementWorkflowService::class)->process($job);

        $this->assertSame('240000.00', $client->payload['total']);
        $this->assertSame('80000.00', $client->payload['items'][0]['unit_price']);
        $this->assertSame('3.00', $client->payload['items'][0]['quantity']);
    }

    public function test_unparseable_monetary_value_never_reaches_analysis(): void
    {
        $job = $this->readyJob();
        $extraction = ExtractionResult::where('gmail_message_id', $job->gmail_message_id)->firstOrFail();
        $fields = $extraction->extracted_fields;
        $fields['fields']['items']['value'][0]['unit_price'] = 'not-a-number';
        $extraction->update(['extracted_fields' => $fields]);
        $this->app->instance(AiAnalysisClient::class, new class implements AiAnalysisClient
        {
            public function analyze(array $payload): array
            {
                throw new \LogicException('Invalid numeric input must not reach FastAPI.');
            }
        });

        $result = app(ProcurementWorkflowService::class)->process($job);

        $this->assertSame('NEEDS_REVIEW', $result->workflow_stage);
        $this->assertDatabaseHas('processing_errors', ['error_code' => 'invalid_sanitized_fields', 'retryable' => false]);
    }

    public function test_transient_analysis_failure_is_retryable_and_queue_failure_finishes_in_review(): void
    {
        $job = $this->readyJob();
        $this->app->instance(AiAnalysisClient::class, new class implements AiAnalysisClient
        {
            public function analyze(array $payload): array
            {
                throw new AnalysisTransientException('synthetic service outage');
            }
        });

        try {
            app(ProcurementWorkflowService::class)->process($job);
            $this->fail('The temporary service outage was swallowed.');
        } catch (AnalysisTransientException) {
            $this->assertSame('RENDER_RETRYABLE', $job->fresh()->workflow_stage);
            $this->assertSame(1, $job->fresh()->attempt_count);
        }

        (new AnalyzeProcurementJob($job->id))->failed(new \RuntimeException('synthetic retry exhaustion'));
        $this->assertSame('NEEDS_REVIEW', $job->fresh()->workflow_stage);
        $this->assertDatabaseHas('processing_errors', ['error_code' => 'render_retries_exhausted', 'retryable' => false]);
    }

    public function test_invalid_analysis_response_requires_human_review_without_retry(): void
    {
        $job = $this->readyJob();
        $this->app->instance(AiAnalysisClient::class, new class implements AiAnalysisClient
        {
            public function analyze(array $payload): array
            {
                throw new AnalysisResponseException('synthetic invalid response');
            }
        });

        $result = app(ProcurementWorkflowService::class)->process($job);

        $this->assertSame('NEEDS_REVIEW', $result->workflow_stage);
        $this->assertSame(0, $result->attempt_count);
        $this->assertDatabaseHas('processing_errors', ['error_code' => 'invalid_render_response', 'retryable' => false]);
    }

    public function test_http_client_uses_server_header(): void
    {
        config([
            'services.ai_analysis.base_url' => 'https://render.example',
            'services.ai_analysis.service_key' => 'synthetic-service-key',
            'services.ai_analysis.retry_times' => 0,
        ]);
        $payload = $this->httpPayload();
        Http::fake(['https://render.example/v1/analyze-procurement' => Http::response([
            'request_id' => $payload['request_id'],
            'status' => 'analysis_completed',
            'classification' => ['category' => 'IT Equipment'],
            'policy_citations' => [],
        ])]);

        $result = (new HttpAiAnalysisClient)->analyze($payload);

        $this->assertSame('analysis_completed', $result['status']);
        Http::assertSent(function ($request) {
            return $request->hasHeader('X-ProcurePilot-Service-Key', 'synthetic-service-key')
                && ! array_key_exists('raw_email_body', $request->data());
        });

    }

    public function test_http_client_rejects_invalid_response(): void
    {
        config([
            'services.ai_analysis.base_url' => 'https://render.example',
            'services.ai_analysis.service_key' => 'synthetic-service-key',
            'services.ai_analysis.retry_times' => 0,
        ]);
        Http::fake(['https://render.example/v1/analyze-procurement' => Http::response(['unexpected' => true])]);

        $this->expectException(AnalysisResponseException::class);
        (new HttpAiAnalysisClient)->analyze($this->httpPayload());
    }

    private function readyJob(string $extractionStatus = 'READY_FOR_CHECKS'): IngestionJob
    {
        $organization = Organization::create(['name' => 'Workflow Tenant', 'slug' => 'workflow-'.uniqid()]);
        $user = User::factory()->create(['organization_id' => $organization->id]);
        $connection = GmailConnection::create([
            'organization_id' => $organization->id,
            'owner_user_id' => $user->id,
            'gmail_account_email' => 'workflow@example.test',
            'status' => 'CONNECTED',
        ]);
        $message = GmailMessage::create([
            'gmail_connection_id' => $connection->id,
            'gmail_message_id' => 'synthetic-workflow-message',
            'status' => 'PARSED',
        ]);
        ExtractionResult::create([
            'gmail_message_id' => $message->id,
            'status' => $extractionStatus,
            'extracted_fields' => [
                'intent' => 'PROCUREMENT_REQUEST',
                'fields' => [
                    'department' => ['value' => 'Sales'],
                    'supplier' => ['value' => 'Synthetic Supplier'],
                    'currency' => ['value' => 'BDT'],
                    'total' => ['value' => '100000.00'],
                    'items' => ['value' => [[
                        'description' => 'Synthetic network switch',
                        'quantity' => '2.00',
                        'unit_price' => '50000.00',
                    ]], ],
                ],
            ],
            'field_provenance' => [],
            'conflicts' => [],
            'human_review_required' => true,
        ]);

        return IngestionJob::create([
            'gmail_message_id' => $message->id,
            'idempotency_key' => '00000000-0000-0000-0000-000000000501',
            'status' => 'READY_FOR_CHECKS',
            'workflow_stage' => 'READY_FOR_CHECKS',
        ]);
    }

    /** @return array<string, mixed> */
    private function httpPayload(): array
    {
        return [
            'request_id' => '00000000-0000-0000-0000-000000000502',
            'organization_id' => 1,
            'permissions' => ['policy.read'],
            'currency' => 'BDT',
            'total' => '100000.00',
            'items' => [['description' => 'Synthetic network switch', 'quantity' => '2.00', 'unit_price' => '50000.00']],
        ];
    }
}
