<?php

namespace Database\Seeders;

use App\Models\Participant;
use App\Models\User;
use App\Services\CycleService;
use Illuminate\Database\Seeder;

/** Datos de prueba (DDS 4.14.3): participantes 0001 y 0002, un operador y el ciclo del día. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('distribank.seed_participants') as $code => $p) {
            Participant::query()->updateOrCreate(['code' => $code], [
                'name' => $p['name'], 'base_url' => $p['url'], 'secret' => $p['secret'], 'status' => Participant::ACTIVO,
            ]);
        }

        User::query()->firstOrCreate(['email' => 'operador@districlear.test'], [
            'name' => 'Operador DistriClear', 'password' => (string) env('SEED_PASSWORD', 'Distribank#2026'), 'role' => User::OPERADOR,
        ]);

        app(CycleService::class)->current();
    }
}
