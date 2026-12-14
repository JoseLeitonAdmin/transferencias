<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\TransferRequestData;
use App\Domain\Exceptions\IdempotencyConflictException;
use App\Models\AuditEvent;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transfers)
    {
    }

    /** UI-05: la pantalla genera la clave de idempotencia al abrirse. */
    public function create(Request $request): View
    {
        return view('transfers.create', [
            'accounts' => $request->user()->accounts()->where('type', 'CLIENTE')->orderBy('id')->get(),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'origin_account' => ['required', 'string', 'max:40'],
            'destination_account' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:140'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $origin = $this->ownAccount($request->user(), $data['origin_account']);

        try {
            $result = $this->transfers->transfer(new TransferRequestData(
                $request->user(),
                $origin->code,
                $data['destination_account'],
                $data['amount'],
                $data['description'] ?? null,
                strtolower($data['idempotency_key']),
            ));
        } catch (IdempotencyConflictException) {
            return back()->withInput()->withErrors(['amount' => 'Esta solicitud ya se procesó con otros datos. Vuelva a abrir el formulario.']);
        }

        return redirect()->route('transfers.show', $result->transfer->id);
    }

    /** UI-06: seguimiento y comprobante con línea de estados en tiempo real. */
    public function show(Request $request, string $id): View
    {
        abort_unless(Str::isUuid($id), 404);
        $transfer = Transfer::query()->with('origin')->findOrFail($id);
        Gate::forUser($request->user())->authorize('view', $transfer->origin);

        $events = AuditEvent::query()->where('reference_type', 'TRANSFER')->where('reference_id', $transfer->id)->orderBy('id')->get();

        return view('transfers.show', ['transfer' => $transfer, 'events' => $events]);
    }
}
