@extends('layouts.app')
@section('title', 'Comprobante')
@section('content')
<h1>Comprobante de transferencia</h1>
<div class="card">
    <table>
        <tr><th style="width:190px">Código</th><td>{{ $transfer->id }}</td></tr>
        <tr><th>Correlation-ID</th><td>{{ $transfer->correlation_id }}</td></tr>
        <tr><th>Estado</th><td><span id="status" class="badge {{ $transfer->status->value }}">{{ $transfer->status->value }}</span> <span id="reason" class="muted">{{ $transfer->reason }}</span></td></tr>
        <tr><th>Monto</th><td>${{ number_format((float) ($transfer->status->value === 'RECHAZADA' ? 0 : $transfer->amount), 2) }} USD @if($transfer->status->value === 'RECHAZADA')<span class="muted">(solicitado: {{ $transfer->requested_amount }})</span>@endif</td></tr>
        <tr><th>Origen</th><td>{{ $transfer->origin->code }}</td></tr>
        <tr><th>Destino</th><td>{{ $transfer->destination_code }} <span class="muted">({{ $transfer->type ?? '—' }})</span></td></tr>
        @if($transfer->description)<tr><th>Descripción</th><td>{{ $transfer->description }}</td></tr>@endif
        @if($transfer->end_to_end_id)<tr><th>EndToEndId</th><td>{{ $transfer->end_to_end_id }}</td></tr>@endif
    </table>
</div>
<div class="card">
    <h2>Línea de estados</h2>
    <ul class="timeline" id="timeline">
        @foreach($events as $e)
            <li><strong>{{ $e->to_status }}</strong> <span class="muted">{{ $e->created_at->timezone(config('distribank.display_timezone'))->format('H:i:s.v') }} {{ $e->reason }}</span></li>
        @endforeach
    </ul>
</div>
<a class="btn" href="{{ route('dashboard') }}">Volver</a>
@push('scripts')
<script>
document.addEventListener('distribank:TransferStatusChanged', e => {
    const d = e.detail;
    if (d.id !== @json($transfer->id)) return;
    const s = document.getElementById('status');
    s.textContent = d.status; s.className = 'badge ' + d.status;
    document.getElementById('reason').textContent = d.reason || '';
    const li = document.createElement('li');
    li.innerHTML = '<strong></strong> <span class="muted"></span>';
    li.querySelector('strong').textContent = d.status;
    li.querySelector('span').textContent = new Date(d.at).toLocaleTimeString('es-EC') + ' ' + (d.reason || '');
    document.getElementById('timeline').appendChild(li);
});
</script>
@endpush
@endsection
