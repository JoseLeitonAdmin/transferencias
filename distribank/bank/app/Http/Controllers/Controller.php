<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    /** Cuenta del titular; 403 si es ajena o no existe (no se revela cuál de los dos). */
    protected function ownAccount(User $user, string $code): Account
    {
        $account = Account::query()->where('code', strtoupper(trim($code)))->first();
        abort_if($account === null, 403, 'Cuenta no autorizada.');
        Gate::forUser($user)->authorize('view', $account);

        return $account;
    }
}
