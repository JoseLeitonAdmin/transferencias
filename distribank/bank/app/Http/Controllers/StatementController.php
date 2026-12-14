<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class StatementController extends Controller
{
    /** UI-04: extracto del más reciente al más antiguo, 20 por página. */
    public function __invoke(Request $request, string $code): View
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

        return view('statement', ['account' => $account, 'entries' => $entries]);
    }
}
