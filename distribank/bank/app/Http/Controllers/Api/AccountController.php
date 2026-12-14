<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LedgerEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accounts = $request->user()->accounts()->where('type', 'CLIENTE')->orderBy('id')->get();

        return response()->json(['data' => $accounts->map(fn ($a) => [
            'code' => $a->code, 'balance' => (string) $a->balance, 'currency' => 'USD', 'status' => $a->status,
        ])]);
    }

    public function movements(Request $request, string $code): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $account = $this->ownAccount($request->user(), $code);

        $entries = $account->entries()
            ->with([
                'transfer:id,status,user_id,description',
                'transfer.user:id,name',
                'inbound:id,status,origin_name,description',
            ])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20);

        return LedgerEntryResource::collection($entries);
    }
}
