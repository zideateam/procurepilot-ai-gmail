<?php

namespace App\Providers;

use App\Services\Analysis\AiAnalysisClient;
use App\Services\Analysis\FakeAiAnalysisClient;
use App\Services\Analysis\HttpAiAnalysisClient;
use App\Services\Extraction\ExtractionClient;
use App\Services\Extraction\FakeExtractionClient;
use App\Services\Extraction\OpenAiExtractionClient;
use App\Services\Gmail\GmailApiClient;
use App\Services\Gmail\GoogleGmailApiClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GmailApiClient::class, GoogleGmailApiClient::class);
        $this->app->bind(ExtractionClient::class, function () {
            if (config('services.openai.fake')) {
                return new FakeExtractionClient([
                    'intent' => 'NON_PROCUREMENT',
                    'fields' => [],
                    'conflicts' => [],
                    'missing_fields' => [],
                ]);
            }

            return new OpenAiExtractionClient;
        });
        $this->app->bind(AiAnalysisClient::class, function () {
            return config('services.ai_analysis.driver') === 'http'
                ? new HttpAiAnalysisClient
                : new FakeAiAnalysisClient;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
