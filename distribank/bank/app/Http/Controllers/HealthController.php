<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/** RF-09.5: estado de la base de datos, de Reverb y de la conectividad con la cámara. */
class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $checks = ['database' => $this->database()];

        if ($request->query('scope') !== 'db') {
            $checks['reverb'] = $this->reverb();
            $checks['clearing'] = $this->clearing();
        }

        $up = $checks['database']['status'] === 'up';

        return response()->json([
            'status' => $up ? (collect($checks)->every(fn ($c) => $c['status'] === 'up') ? 'ok' : 'degraded') : 'down',
            'node' => config('distribank.bank_code'),
            'checks' => $checks,
        ], $up ? 200 : 503);
    }

    /** @return array{status:string} */
    private function database(): array
    {
        try {
            DB::select('select 1');

            return ['status' => 'up'];
        } catch (Throwable $e) {
            return ['status' => 'down', 'error' => 'no disponible'];
        }
    }

    /** @return array{status:string} */
    private function reverb(): array
    {
        $socket = @fsockopen((string) config('broadcasting.connections.reverb.options.host'), (int) config('broadcasting.connections.reverb.options.port'), $errno, $err, 0.5);
        if ($socket === false) {
            return ['status' => 'down'];
        }
        fclose($socket);

        return ['status' => 'up'];
    }

    /** @return array{status:string} */
    private function clearing(): array
    {
        try {
            $ok = Http::timeout(1)->connectTimeout(1)->get(rtrim((string) config('distribank.clearing.url'), '/').'/health?scope=db')->successful();

            return ['status' => $ok ? 'up' : 'down'];
        } catch (Throwable) {
            return ['status' => 'down'];
        }
    }
}
