<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Panel') · DistriClear</title>
    <style>
        :root { --bg:#f3f5f4; --card:#fff; --ink:#1c2420; --muted:#68746d; --brand:#14614a; --ok:#1b8a4b; --warn:#b7791f; --bad:#c0392b; --line:#e0e6e2; }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui, sans-serif; background:var(--bg); color:var(--ink); }
        header { background:var(--brand); color:#fff; padding:.75rem 1.5rem; display:flex; align-items:center; gap:1.5rem; }
        header .brand { font-weight:700; font-size:1.1rem; margin-right:auto } header .code { font-weight:400; opacity:.8; font-size:.85rem }
        main { max-width:1100px; margin:1.5rem auto; padding:0 1rem; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:1.25rem; margin-bottom:1rem; }
        h1 { font-size:1.4rem; margin:.2rem 0 1rem } h2 { font-size:1.1rem; margin:0 0 .75rem }
        table { width:100%; border-collapse:collapse } th, td { text-align:left; padding:.45rem .6rem; border-bottom:1px solid var(--line); font-size:.9rem }
        th { color:var(--muted); font-weight:600 } .num { text-align:right; font-variant-numeric:tabular-nums }
        label { display:block; font-weight:600; margin:.8rem 0 .25rem }
        input, select { padding:.5rem .6rem; border:1px solid #c5cdd8; border-radius:7px; font:inherit; background:#fff }
        .stack input { width:100% }
        button, .btn { display:inline-block; background:var(--brand); color:#fff; border:0; border-radius:7px; padding:.5rem 1rem; font:inherit; cursor:pointer; text-decoration:none }
        button.link { background:none; padding:0; opacity:.9 }
        .err { color:var(--bad); font-size:.85rem } .muted { color:var(--muted) }
        .badge { display:inline-block; padding:.1rem .55rem; border-radius:99px; font-size:.78rem; font-weight:700; background:#e6efe9; color:#2d5a49 }
        .badge.LIQUIDADA, .badge.up, .badge.ABIERTO { background:#dff3e7; color:var(--ok) }
        .badge.RECIBIDA, .badge.ENTREGADA { background:#fbf1d9; color:var(--warn) }
        .badge.RECHAZADA, .badge.down { background:#f9e0dc; color:var(--bad) }
        .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:1rem }
        .row { display:flex; gap:1rem; align-items:end; flex-wrap:wrap } .pager { display:flex; gap:.5rem; margin-top:1rem } .pager a, .pager span { padding:.3rem .7rem; border:1px solid var(--line); border-radius:6px; text-decoration:none; color:var(--brand) }
        .neg { color:var(--bad) } .pos { color:var(--ok) }
    </style>
</head>
<body>
<header>
    <span class="brand">DistriClear <span class="code">(DCL) · Cámara de compensación</span></span>
    @auth
        <span>{{ auth()->user()->name }}</span>
        <form method="post" action="{{ route('logout') }}" style="margin:0">@csrf <button class="link" type="submit">Salir</button></form>
    @endauth
</header>
<main>@yield('content')</main>
</body>
</html>
