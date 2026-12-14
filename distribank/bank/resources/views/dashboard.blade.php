@extends('layouts.app')
@section('title', 'Mis cuentas')
@section('content')
<h1>Mis cuentas</h1>
<div class="grid">
    @forelse($accounts as $a)
        <div class="card">
            <div class="muted">{{ $a->code }}</div>
            <div class="balance" data-balance="{{ $a->code }}">${{ number_format((float) $a->balance, 2) }}</div>
            <span class="badge {{ $a->status }}">{{ $a->status }}</span>
            <div><a class="btn" href="{{ route('statement', $a->code) }}">Ver extracto</a></div>
        </div>
    @empty
        <div class="card">No tiene cuentas.</div>
    @endforelse
</div>
<div class="card">
    <h2>Últimas transferencias</h2>
    <table>
        <tr><th>Fecha</th><th>Destino</th><th class="num">Monto</th><th>Estado</th></tr>
        @forelse($recent as $t)
            <tr>
                <td>{{ $t->created_at->timezone(config('distribank.display_timezone'))->format('d/m/Y H:i:s') }}</td>
                <td><a href="{{ route('transfers.show', $t->id) }}">{{ $t->destination_code }}</a></td>
                <td class="num">${{ number_format((float) ($t->status->value === 'RECHAZADA' ? 0 : $t->amount), 2) }}</td>
                <td><span class="badge {{ $t->status->value }}">{{ $t->status->value }}</span></td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Sin movimientos todavía.</td></tr>
        @endforelse
    </table>
</div>
@endsection
