@extends('layouts.app')
@section('title', 'Panel de la cámara')
@section('content')
<h1>Panel de la cámara</h1>

<div class="grid">
    @foreach($health as $h)
        <div class="card">
            <div class="muted">Participante {{ $h['participant']->code }}</div>
            <strong>{{ $h['participant']->name }}</strong>
            <div><span class="badge {{ $h['up'] ? 'up' : 'down' }}">{{ $h['up'] ? 'EN LÍNEA' : 'SIN RESPUESTA' }}</span></div>
            <div class="muted" style="font-size:.8rem">{{ $h['participant']->base_url }}</div>
        </div>
    @endforeach
    <div class="card">
        <div class="muted">Ciclo vigente</div>
        <strong>{{ $cycle->business_date->format('d/m/Y') }}</strong>
        <div><span class="badge {{ $cycle->status }}">{{ $cycle->status }}</span></div>
    </div>
</div>

<div class="card">
    <h2>Posiciones netas del ciclo</h2>
    <table>
        <tr><th>Participante</th><th class="num">Débitos</th><th class="num">Créditos</th><th class="num">Posición neta</th></tr>
        @foreach($positions as $p)
            <tr>
                <td>{{ $p->participant->code }} · {{ $p->participant->name }}</td>
                <td class="num">${{ number_format((float) $p->total_debits, 2) }}</td>
                <td class="num">${{ number_format((float) $p->total_credits, 2) }}</td>
                <td class="num {{ bccomp((string) $p->net_position, '0', 2) < 0 ? 'neg' : 'pos' }}">${{ number_format((float) $p->net_position, 2) }}</td>
            </tr>
        @endforeach
        <tr><th>Suma</th><th class="num">${{ number_format((float) $positions->sum('total_debits'), 2) }}</th><th class="num">${{ number_format((float) $positions->sum('total_credits'), 2) }}</th><th class="num">${{ number_format((float) $positions->sum('net_position'), 2) }}</th></tr>
    </table>
</div>

<div class="card">
    <h2>Órdenes recibidas</h2>
    <form method="get" class="row" action="{{ route('monitor') }}">
        <div><label for="bank">Banco</label>
            <select id="bank" name="bank"><option value="">Todos</option>
                @foreach($participants as $p)<option value="{{ $p->code }}" @selected($filters['bank'] === $p->code)>{{ $p->code }} · {{ $p->name }}</option>@endforeach
            </select></div>
        <div><label for="date">Fecha</label><input id="date" type="date" name="date" value="{{ $filters['date'] }}"></div>
        <button type="submit">Filtrar</button>
    </form>
    <table style="margin-top:1rem">
        <tr><th>Hora</th><th>EndToEndId</th><th>Ordenante</th><th>Beneficiario</th><th class="num">Monto</th><th>Estado</th><th>Motivo</th></tr>
        @forelse($payments as $p)
            <tr>
                <td>{{ $p->created_at->timezone(config('distribank.display_timezone'))->format('d/m H:i:s') }}</td>
                <td title="{{ $p->uetr }}">{{ \Illuminate\Support\Str::limit($p->end_to_end_id, 14) }}</td>
                <td>{{ $p->debtor->code }}</td>
                <td>{{ $p->creditor_code }}</td>
                <td class="num">${{ number_format((float) $p->amount, 2) }}</td>
                <td><span class="badge {{ $p->status->value }}">{{ $p->status->value }}</span></td>
                <td>{{ $p->reason_code }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">Sin órdenes para este filtro.</td></tr>
        @endforelse
    </table>
    <div class="pager">
        @if($payments->previousPageUrl()) <a href="{{ $payments->previousPageUrl() }}">« Anteriores</a> @endif
        <span>Página {{ $payments->currentPage() }} de {{ $payments->lastPage() }}</span>
        @if($payments->nextPageUrl()) <a href="{{ $payments->nextPageUrl() }}">Siguientes »</a> @endif
    </div>
</div>

@if($closed->isNotEmpty())
<div class="card">
    <h2>Ciclos cerrados recientes</h2>
    <table>
        @foreach($closed as $c)<tr><td>{{ $c->business_date->format('d/m/Y') }}</td><td><span class="badge">{{ $c->status }}</span></td><td class="muted">{{ $c->closed_at?->timezone(config('distribank.display_timezone'))->format('d/m/Y H:i') }}</td></tr>@endforeach
    </table>
</div>
@endif
@endsection
