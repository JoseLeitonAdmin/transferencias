<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/** RF-01.4: titularidad de la cuenta; el intento ajeno se registra. */
class AccountPolicy
{
    public function view(User $user, Account $account): bool
    {
        $allowed = $account->user_id === $user->id && $account->isClient();
        if (! $allowed) {
            Log::channel('security')->warning('foreign_account_access', ['user_id' => $user->id, 'account' => $account->code]);
        }

        return $allowed;
    }

    public function debit(User $user, Account $account): bool
    {
        return $this->view($user, $account);
    }
}
