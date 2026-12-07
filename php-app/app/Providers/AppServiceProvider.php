<?php

namespace App\Providers;

use App\Services\Gmail\GmailApiClient;
use App\Services\Gmail\GoogleGmailApiClient;
use App\Services\Analysis\AiAnalysisClient;
use App\Services\Analysis\FakeAiAnalysisClient;
use App\Services\Extraction\ExtractionClient;
use App\Services\Extraction\OpenAiExtractionClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GmailApiClient::class, GoogleGmailApiClient::class);
        $this->app->bind(ExtractionClient::class, OpenAiExtractionClient::class);
        $this->app->bind(AiAnalysisClient::class, FakeAiAnalysisClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
