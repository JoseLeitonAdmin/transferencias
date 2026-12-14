@extends('layouts.app')
@section('title', 'Iniciar sesión')
@section('content')
<div class="card" style="max-width:420px;margin:2rem auto">
    <h1>Iniciar sesión</h1>
    <form method="post" action="{{ url('login') }}">
        @csrf
        <label for="email">Correo</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus>
        <label for="password">Contraseña</label>
        <input id="password" name="password" type="password" required>
        @error('email') <p class="err">{{ $message }}</p> @enderror
        <button type="submit">Entrar</button>
    </form>
    <p class="muted">¿Sin cuenta? <a href="{{ route('register') }}">Regístrese</a></p>
</div>
@endsection
