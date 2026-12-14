<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Account;
use App\Policies\AccountPolicy;
use App\Services\CorrelationContext;
use App\Transfers\IntrabankTransferStrategy;
use App\Transfers\InterbankTransferStrategy;
use App\Transfers\TransferStrategyFactory;
use DistriBank\Iso20022\IsoXmlValidator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CorrelationContext::class);
        $this->app->singleton(IsoXmlValidator::class);

        $this->app->tag([IntrabankTransferStrategy::class, InterbankTransferStrategy::class], 'transfer.strategies');
        $this->app->when(TransferStrategyFactory::class)->needs('$strategies')->giveTagged('transfer.strategies');
    }

    public function boot(): void
    {
        Gate::policy(Account::class, AccountPolicy::class);
    }
}
