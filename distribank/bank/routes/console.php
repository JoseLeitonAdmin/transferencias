<?php

use Illuminate\Support\Facades\Schedule;

// RF-10: tareas programadas que sustituyen a las colas (ejecutadas por `schedule:work`)
Schedule::command('outbox:dispatch')->everyFiveSeconds()->withoutOverlapping();
Schedule::command('transfers:verify-pending')->everyTenSeconds()->withoutOverlapping();
Schedule::command('inbound:reconcile')->everyThirtySeconds()->withoutOverlapping();
Schedule::command('ledger:verify')->dailyAt('00:05')->timezone('America/Guayaquil');
Schedule::command('auth:purge-revoked-tokens')->dailyAt('03:00')->timezone('America/Guayaquil');
