@extends('layouts.app')
@section('title', 'Extracto')
@section('content')
<h1>Extracto de {{ $account->code }}</h1>
<div class="card">
    Saldo: <strong data-balance="{{ $account->code }}">${{ number_format((float) $account->balance, 2) }}</strong>
    <span class="badge {{ $account->status }}">{{ $account->status }}</span>
</div>
<div class="card">
    <table>
        <tr><th>Fecha y hora</th><th>Tipo</th><th class="num">Monto</th><th class="num">Saldo</th><th>Contraparte</th><th>Estado</th></tr>
        @forelse($entries as $e)
            @php($st = $e->transfer?->status->value ?? $e->inbound?->status->value)
            @php($senderName = $e->inbound?->origin_name ?? $e->transfer?->user?->name)
            @php($senderDescription = $e->inbound?->description ?? $e->transfer?->description)
            <tr>
                <td>{{ $e->created_at->timezone(config('distribank.display_timezone'))->format('d/m/Y H:i:s') }}</td>
                <td>{{ $e->entry_type }} <span class="muted">{{ $e->memo }}</span></td>
                <td class="num">${{ number_format((float) $e->amount, 2) }}</td>
                <td class="num">${{ number_format((float) $e->balance_after, 2) }}</td>
                <td>
                    @if($senderName)<strong>{{ $senderName }}</strong><br>@endif
                    {{ $e->counterparty ?? '—' }}
                    @if($senderDescription)<br><span class="muted">{{ $senderDescription }}</span>@endif
                </td>
                <td>@if($st)<span class="badge {{ $st }}">{{ $st }}</span>@else — @endif</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">Sin movimientos.</td></tr>
        @endforelse
    </table>
    <div class="pager">
        @if($entries->previousPageUrl()) <a href="{{ $entries->previousPageUrl() }}">« Más recientes</a> @endif
        <span>Página {{ $entries->currentPage() }} de {{ $entries->lastPage() }}</span>
        @if($entries->nextPageUrl()) <a href="{{ $entries->nextPageUrl() }}">Más antiguos »</a> @endif
    </div>
</div>
@endsection
