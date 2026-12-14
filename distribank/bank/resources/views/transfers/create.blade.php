@extends('layouts.app')
@section('title', 'Nueva transferencia')
@section('content')
<h1>Nueva transferencia</h1>
<div class="card" style="max-width:560px">
    <form method="post" action="{{ route('transfers.store') }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
        <label for="origin_account">Cuenta origen</label>
        <select id="origin_account" name="origin_account" required>
            @foreach($accounts as $a)
                <option value="{{ $a->code }}" @selected(old('origin_account') === $a->code)>{{ $a->code }} · ${{ number_format((float) $a->balance, 2) }}</option>
            @endforeach
        </select>
        <label for="destination_account">Cuenta destino (EC + entidad + número)</label>
        <input id="destination_account" name="destination_account" value="{{ old('destination_account') }}" placeholder="EC00020000000003" required>
        <label for="amount">Monto (USD)</label>
        <input id="amount" name="amount" inputmode="decimal" value="{{ old('amount') }}" placeholder="10.00" required>
        <label for="description">Descripción</label>
        <input id="description" name="description" maxlength="140" value="{{ old('description') }}">
        @foreach(['origin_account','destination_account','amount','description','idempotency_key'] as $f)
            @error($f) <p class="err">{{ $message }}</p> @enderror
        @endforeach
        <button type="submit">Transferir</button>
    </form>
    <p class="muted">Códigos de entidad: 0001 Banco A, 0002 Banco B. Máximo $10 000.00 por operación.</p>
</div>
@endsection
