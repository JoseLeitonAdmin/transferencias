<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Clearing\ClearingHouseConnector;
use App\Domain\Exceptions\ClearingTimeoutException;
use App\Domain\Exceptions\ClearingUnavailableException;
use App\Domain\Exceptions\PaymentNotFoundException;
use App\Models\AuditEvent;
use App\Models\InboundTransfer;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** CU-10 / UI-08: búsqueda por código de transferencia o correlation-ID y línea de tiempo. */
class AuditController extends Controller
{
    public function __construct(private readonly ClearingHouseConnector $connector)
    {
    }

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            return view('audit.index', ['query' => null, 'result' => null]);
        }

        $transfers = collect();
        $inbounds = collect();
        $events = collect();
        if (Str::isUuid($query)) {
            $transfers = Transfer::query()->where('id', $query)->orWhere('correlation_id', $query)->get();
            $inbounds = InboundTransfer::query()->where('correlation_id', $query)->get();
            $events = AuditEvent::query()->where('correlation_id', $query)
                ->orWhere(fn ($q) => $q->where('reference_type', 'TRANSFER')->whereIn('reference_id', $transfers->pluck('id')))
                ->orderBy('id')->get();
        } else {
            $transfers = Transfer::query()->where('end_to_end_id', $query)->get();
            $events = AuditEvent::query()->where('reference_type', 'TRANSFER')->whereIn('reference_id', $transfers->pluck('id'))->orderBy('id')->get();
        }

        // Estado informado por la cámara para las interbancarias (RF-09.6); si no responde, solo la parte local
        $clearing = [];
        foreach ($transfers->where('type', Transfer::INTERBANCARIA)->whereNotNull('end_to_end_id') as $t) {
            try {
                $r = $this->connector->status($t->end_to_end_id);
                $clearing[$t->id] = ['ok' => true, 'status' => $r->status->code.($r->status->reason ? ' ('.$r->status->reason.')' : '')];
            } catch (PaymentNotFoundException) {
                $clearing[$t->id] = ['ok' => true, 'status' => 'La cámara no conoce la orden'];
            } catch (ClearingUnavailableException|ClearingTimeoutException) {
                $clearing[$t->id] = ['ok' => false, 'status' => 'La cámara no respondió: se muestra solo la parte local.'];
            }
        }

        return view('audit.index', [
            'query' => $query,
            'result' => compact('transfers', 'inbounds', 'events', 'clearing'),
        ]);
    }
}
