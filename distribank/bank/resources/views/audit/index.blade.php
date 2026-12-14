@extends('layouts.app')
@section('title', 'Auditoría')
@section('content')
<h1>Auditoría</h1>
<div class="card">
    <form method="get" action="{{ route('audit.index') }}">
        <label for="q">Código de transferencia, correlation-ID o EndToEndId</label>
        <input id="q" name="q" value="{{ $query }}" placeholder="UUID de la transferencia o del correlation-ID" required>
        <button type="submit">Buscar</button>
    </form>
</div>
@if($result)
    @foreach($result['transfers'] as $t)
        <div class="card">
            <h2>Transferencia {{ $t->id }} <span class="badge {{ $t->status->value }}">{{ $t->status->value }}</span></h2>
            <div class="muted">{{ $t->type }} · ${{ number_format((float) $t->amount, 2) }} · {{ $t->destination_code }} · correlation {{ $t->correlation_id }}</div>
            @isset($result['clearing'][$t->id])
                @if($result['clearing'][$t->id]['ok'])
                    <p>Estado informado por la cámara: <strong>{{ $result['clearing'][$t->id]['status'] }}</strong></p>
                @else
                    <div class="alert">{{ $result['clearing'][$t->id]['status'] }}</div>
                @endif
            @endisset
        </div>
    @endforeach
    @foreach($result['inbounds'] as $i)
        <div class="card"><h2>Crédito entrante #{{ $i->id }} <span class="badge {{ $i->status->value }}">{{ $i->status->value }}</span></h2>
            <div class="muted">${{ number_format((float) $i->amount, 2) }} desde el banco {{ $i->origin_bank }} · {{ $i->end_to_end_id }}</div></div>
    @endforeach
    <div class="card">
        <h2>Línea de tiempo</h2>
        <table>
            <tr><th>Hora (Guayaquil)</th><th>Nodo</th><th>Evento</th><th>Estado</th><th>Motivo</th></tr>
            @forelse($result['events'] as $e)
                <tr>
                    <td>{{ $e->created_at->timezone(config('distribank.display_timezone'))->format('d/m/Y H:i:s.u') }}</td>
                    <td>{{ $e->node }}</td><td>{{ $e->event }}</td>
                    <td>{{ $e->from_status ?? '∅' }} → {{ $e->to_status }}</td><td>{{ $e->reason }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Sin eventos para «{{ $query }}».</td></tr>
            @endforelse
        </table>
    </div>
@endif
@endsection
