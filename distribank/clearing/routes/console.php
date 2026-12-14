<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('outbox:dispatch')->everyFiveSeconds()->withoutOverlapping();
Schedule::command('clearing:close-cycle')->dailyAt('23:55')->timezone('America/Guayaquil');
Schedule::command('ledger:verify')->dailyAt('00:05')->timezone('America/Guayaquil');
