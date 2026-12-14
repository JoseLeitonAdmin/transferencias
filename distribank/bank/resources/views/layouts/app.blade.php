<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Inicio') · {{ config('distribank.bank_name') }} · DistriBank</title>
    <style>
        :root { --bg:#f4f6fa; --card:#fff; --ink:#1b2430; --muted:#6a7686; --brand:#0b5cad; --ok:#1b8a4b; --warn:#b7791f; --bad:#c0392b; --line:#e3e8ef; }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui, sans-serif; background:var(--bg); color:var(--ink); }
        header { background:var(--brand); color:#fff; padding:.75rem 1.5rem; display:flex; align-items:center; gap:1.5rem; }
        header a { color:#fff; text-decoration:none; opacity:.9 } header a:hover { opacity:1 }
        header .brand { font-weight:700; font-size:1.1rem; margin-right:auto }
        header .code { font-weight:400; opacity:.8; font-size:.85rem }
        main { max-width:960px; margin:1.5rem auto; padding:0 1rem; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:1.25rem; margin-bottom:1rem; }
        h1 { font-size:1.4rem; margin:.2rem 0 1rem } h2 { font-size:1.1rem; margin:0 0 .75rem }
        table { width:100%; border-collapse:collapse } th, td { text-align:left; padding:.5rem .6rem; border-bottom:1px solid var(--line); font-size:.92rem }
        th { color:var(--muted); font-weight:600 }
        .num { text-align:right; font-variant-numeric:tabular-nums }
        label { display:block; font-weight:600; margin:.8rem 0 .25rem }
        input, select, textarea { width:100%; padding:.55rem .65rem; border:1px solid #c5cdd8; border-radius:7px; font:inherit; background:#fff }
        button, .btn { display:inline-block; background:var(--brand); color:#fff; border:0; border-radius:7px; padding:.55rem 1rem; font:inherit; cursor:pointer; text-decoration:none; margin-top:1rem }
        button.link { background:none; color:#fff; padding:0; margin:0; opacity:.9 }
        .err { color:var(--bad); font-size:.85rem; margin:.25rem 0 0 }
        .muted { color:var(--muted) }
        .badge { display:inline-block; padding:.1rem .55rem; border-radius:99px; font-size:.78rem; font-weight:700; background:#e8eef6; color:#34506f }
        .badge.COMPLETADA, .badge.ACREDITADA, .badge.ACTIVA { background:#dff3e7; color:var(--ok) }
        .badge.RETENIDA, .badge.EN_VERIFICACION, .badge.PENDIENTE { background:#fbf1d9; color:var(--warn) }
        .badge.REVERTIDA, .badge.RECHAZADA, .badge.ANULADA, .badge.BLOQUEADA { background:#f9e0dc; color:var(--bad) }
        .balance { font-size:1.7rem; font-weight:700 }
        .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(270px,1fr)); gap:1rem }
        .timeline { list-style:none; padding:0; margin:0; border-left:3px solid var(--line) }
        .timeline li { padding:.35rem 0 .35rem 1rem; position:relative }
        .timeline li::before { content:""; position:absolute; left:-8px; top:.75rem; width:13px; height:13px; border-radius:50%; background:var(--brand) }
        #toast { position:fixed; right:1rem; top:1rem; background:#1b2430; color:#fff; padding:.8rem 1.1rem; border-radius:9px; box-shadow:0 6px 24px #0004; display:none; max-width:320px; z-index:9 }
        .alert { padding:.7rem 1rem; border-radius:8px; margin-bottom:1rem; background:#fbf1d9; color:#7a5513 }
        .pager { display:flex; gap:.5rem; margin-top:1rem } .pager a, .pager span { padding:.3rem .7rem; border:1px solid var(--line); border-radius:6px; text-decoration:none; color:var(--brand) }
    </style>
</head>
<body>
<header>
    <span class="brand">{{ config('distribank.bank_name') }} <span class="code">({{ config('distribank.bank_code') }})</span></span>
    @auth
        @if(auth()->user()->isClient())
            <a href="{{ route('dashboard') }}">Mis cuentas</a>
            <a href="{{ route('transfers.create') }}">Transferir</a>
        @else
            <a href="{{ route('audit.index') }}">Auditoría</a>
        @endif
        <span>{{ auth()->user()->name }}</span>
        <form method="post" action="{{ route('logout') }}" style="margin:0">@csrf <button class="link" type="submit">Salir</button></form>
    @endauth
</header>
<main>
    @yield('content')
</main>
<div id="toast" role="status" aria-live="polite"></div>
@auth
    @if(auth()->user()->isClient())
        @include('partials.realtime')
    @endif
@endauth
@stack('scripts')
</body>
</html>
