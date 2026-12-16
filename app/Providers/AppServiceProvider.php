<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Integrations\Contracts\TaxGatewayInterface;
use App\Domains\Integrations\Drivers\LiveCapableTaxGateway;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TaxGatewayInterface::class, LiveCapableTaxGateway::class);
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
