<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Data\TransferRequestData;
use App\Domain\Exceptions\IdempotencyConflictException;
use App\Domain\TransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transfers)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');
        if (! Str::isUuid($key)) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'La cabecera Idempotency-Key (UUID) es obligatoria.']);
        }
        $data = $request->validate([
            'origin_account' => ['required', 'string', 'max:40'],
            'destination_account' => ['required', 'string', 'max:40'],
            'amount' => ['required'],
            'description' => ['nullable', 'string', 'max:140'],
        ]);
        if (! is_scalar($data['amount'])) {
            throw ValidationException::withMessages(['amount' => 'Monto inválido.']);
        }

        $origin = $this->ownAccount($request->user(), $data['origin_account']);   // 403 si es ajena (RF-01.4)

        try {
            $result = $this->transfers->transfer(new TransferRequestData(
                $request->user(),
                $origin->code,
                $data['destination_account'],
                (string) $data['amount'],
                $data['description'] ?? null,
                strtolower($key),
            ));
        } catch (IdempotencyConflictException) {
            return response()->json(['message' => 'La clave de idempotencia ya se usó con otro contenido.'], 409);
        }

        $t = $result->transfer->load('origin');
        $http = match (true) {
            $t->status === TransferStatus::RECHAZADA => 422,
            $t->status === TransferStatus::REVERTIDA && $t->reason === 'CAMARA_NO_DISPONIBLE' => 503,
            $t->status === TransferStatus::REVERTIDA => 422,
            $result->replayed => 200,
            default => 201,
        };

        return (new TransferResource($t))->response()->setStatusCode($http);
    }

    public function show(Request $request, string $id): TransferResource
    {
        abort_unless(Str::isUuid($id), 404);
        $transfer = Transfer::query()->with('origin')->findOrFail($id);
        if ($transfer->user_id !== $request->user()->id) {
            Gate::forUser($request->user())->authorize('view', $transfer->origin);   // registra el intento y responde 403
        }

        return new TransferResource($transfer);
    }
}
