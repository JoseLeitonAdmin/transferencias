<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\RevokedToken;
use Illuminate\Console\Command;

/** RF-10.6: elimina los jti revocados que ya expiraron. */
class PurgeRevokedTokens extends Command
{
    protected $signature = 'auth:purge-revoked-tokens';

    protected $description = 'Elimina los jti revocados ya expirados';

    public function handle(): int
    {
        $n = RevokedToken::query()->where('expires_at', '<', now())->delete();
        $this->line("Eliminados: {$n}");

        return self::SUCCESS;
    }
}
