<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Gateway\ParticipantGateway;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Position;
use App\Models\SettlementCycle;
use App\Services\CycleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CU-12 / UI-09: panel del operador con órdenes, posiciones netas y salud de los participantes. */
class MonitorController extends Controller
{
    public function __construct(private readonly ParticipantGateway $gateway, private readonly CycleService $cycles)
    {
    }

    public function __invoke(Request $request): View
    {
        $bank = (string) $request->query('bank', '');
        $date = (string) $request->query('date', '');
        $tz = config('distribank.display_timezone');

        $payments = Payment::query()->with(['debtor:id,code,name', 'creditor:id,code,name'])
            ->when($bank !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('debtor', fn ($d) => $d->where('code', $bank))
                ->orWhere('creditor_code', $bank)))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1, function ($q) use ($date, $tz) {
                $start = CarbonImmutable::parse($date, $tz)->startOfDay()->utc();
                $q->whereBetween('created_at', [$start, $start->addDay()]);
            })
            ->orderByDesc('id')->paginate(25)->withQueryString();

        $cycle = $this->cycles->current();
        $positions = Position::query()->with('participant:id,code,name')->where('cycle_id', $cycle->id)->orderBy('participant_id')->get();

        $health = Participant::query()->orderBy('code')->get()->map(fn (Participant $p) => [
            'participant' => $p, 'up' => $this->gateway->health($p),
        ]);

        return view('monitor', [
            'payments' => $payments,
            'positions' => $positions,
            'cycle' => $cycle,
            'closed' => SettlementCycle::query()->where('status', SettlementCycle::CERRADO)->orderByDesc('business_date')->limit(5)->get(),
            'health' => $health,
            'participants' => Participant::query()->orderBy('code')->get(),
            'filters' => ['bank' => $bank, 'date' => $date],
        ]);
    }
}
