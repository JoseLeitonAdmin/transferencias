<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Gateway\ParticipantGateway;
use App\Models\Participant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** RF-09.5: base de datos y conectividad con los participantes. */
class HealthController extends Controller
{
    public function __invoke(Request $request, ParticipantGateway $gateway): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = ['status' => 'up'];
        } catch (Throwable) {
            return response()->json(['status' => 'down', 'node' => 'DCL', 'checks' => ['database' => ['status' => 'down']]], 503);
        }

        $checks = ['database' => $db];
        if ($request->query('scope') !== 'db') {
            foreach (Participant::query()->orderBy('code')->get() as $p) {
                $checks['participant_'.$p->code] = ['status' => $gateway->health($p) ? 'up' : 'down'];
            }
        }
        $all = collect($checks)->every(fn ($c) => $c['status'] === 'up');

        return response()->json(['status' => $all ? 'ok' : 'degraded', 'node' => 'DCL', 'checks' => $checks]);
    }
}
