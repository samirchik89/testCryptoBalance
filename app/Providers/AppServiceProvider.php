<?php

namespace App\Providers;

use App\Contracts\BlockchainClientInterface;
use App\Services\StubBlockchainClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BlockchainClientInterface::class, StubBlockchainClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
