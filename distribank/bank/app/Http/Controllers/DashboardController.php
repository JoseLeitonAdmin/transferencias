<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** UI-03: resumen de cuentas con saldo en tiempo real. */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        if ($user->isAuditor()) {
            return view('audit.index', ['query' => null, 'result' => null]);
        }

        return view('dashboard', [
            'accounts' => $user->accounts()->where('type', 'CLIENTE')->orderBy('id')->get(),
            'recent' => Transfer::query()->where('user_id', $user->id)->latest()->limit(8)->get(),
        ]);
    }
}
