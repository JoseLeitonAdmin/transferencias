<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\CorrelationContext;
use DistriBank\Iso20022\IsoXmlValidator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CorrelationContext::class);
        $this->app->singleton(IsoXmlValidator::class);
    }
}
