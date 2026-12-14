@extends('layouts.app')
@section('title', 'Registro')
@section('content')
<div class="card" style="max-width:460px;margin:2rem auto">
    <h1>Crear cuenta en {{ config('distribank.bank_name') }}</h1>
    <form method="post" action="{{ url('register') }}">
        @csrf
        @foreach ([['name','Nombre completo','text'],['national_id','Cédula (10 dígitos)','text'],['email','Correo','email'],['password','Contraseña (mín. 8)','password'],['password_confirmation','Confirmar contraseña','password']] as [$f,$l,$t])
            <label for="{{ $f }}">{{ $l }}</label>
            <input id="{{ $f }}" name="{{ $f }}" type="{{ $t }}" value="{{ $t === 'password' ? '' : old($f) }}" required>
            @error($f) <p class="err">{{ $message }}</p> @enderror
        @endforeach
        <button type="submit">Registrarme</button>
    </form>
    <p class="muted">Se abrirá una cuenta con saldo $0.00. <a href="{{ route('login') }}">Ya tengo cuenta</a></p>
</div>
@endsection
