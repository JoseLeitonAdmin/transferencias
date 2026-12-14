<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Protección previa a RefreshDatabase: nunca borrar la base operativa. */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.connections.pgsql.database') !== 'testing') {
            throw new \RuntimeException('Las pruebas solo corren contra la base "testing". Use: docker compose exec -e DB_DATABASE=testing -e LOG_CHANNEL=null <servicio> php artisan test');
        }
    }
}
