<?php

namespace App\Providers;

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
