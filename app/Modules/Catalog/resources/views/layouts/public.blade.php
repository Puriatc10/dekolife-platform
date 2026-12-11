<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.pwa')
    <title>@yield('title', 'فروشگاه') — {{ config('app.brand.fa') }}</title>
    <style>
        :root { --ink:#111827; --muted:#6b7280; --line:#e5e7eb; --brand:#2563eb; --bg:#f7f7f8; }
        * { box-sizing: border-box; }
        body { font-family: Vazirmatn, Tahoma, sans-serif; background:var(--bg); margin:0; color:var(--ink); }
        a { color:inherit; text-decoration:none; }
        header.site { background:#111827; color:#fff; padding:14px 22px; display:flex; gap:18px; align-items:center; flex-wrap:wrap; }
        header.site nav { display:flex; gap:14px; font-size:.9rem; }
        header.site form { margin-inline-start:auto; display:flex; gap:6px; }
        header.site input[type=search] { padding:8px 10px; border-radius:8px; border:1px solid #374151; background:#1f2937; color:#fff; min-width:220px; }
        main { max-width:1120px; margin:22px auto; padding:0 16px; }
        .layout { display:grid; grid-template-columns: 250px 1fr; gap:20px; }
        @media (max-width: 860px) { .layout { grid-template-columns: 1fr; } }
        .card { background:#fff; border-radius:12px; padding:16px; box-shadow:0 1px 3px rgba(0,0,0,.07); }
        aside .card { margin-bottom:14px; }
        aside h3 { font-size:.85rem; color:var(--muted); margin:0 0 8px; font-weight:600; }
        aside ul { list-style:none; margin:0; padding:0; font-size:.88rem; }
        aside ul li { margin:6px 0; }
        aside ul ul { padding-inline-start:14px; font-size:.84rem; color:var(--muted); }
        .filters label { display:block; font-size:.8rem; color:var(--muted); margin:10px 0 4px; }
        .filters input[type=number], .filters input[type=text], .filters select { width:100%; padding:8px; border:1px solid var(--line); border-radius:8px; }
        .filters .row { display:flex; gap:6px; }
        .grid { display:grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap:14px; }
        .product { background:#fff; border-radius:12px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.07); display:flex; flex-direction:column; }
        .product .thumb { aspect-ratio: 4/3; background:#eef1f5 center/cover no-repeat; display:block; }
        .product .body { padding:12px; display:flex; flex-direction:column; gap:6px; flex:1; }
        .product h2 { font-size:.95rem; margin:0; }
        .muted { color:var(--muted); font-size:.8rem; }
        .price { font-weight:700; }
        .strike { text-decoration: line-through; color:var(--muted); font-size:.8rem; font-weight:400; }
        .badge { display:inline-block; font-size:.72rem; padding:2px 8px; border-radius:999px; }
        .badge.ok { background:#ecfdf5; color:#047857; }
        .badge.no { background:#fef2f2; color:#b91c1c; }
        .badge.sale { background:#fff7ed; color:#c2410c; }
        .button { display:inline-block; background:var(--brand); color:#fff; padding:8px 14px; border-radius:8px; font-size:.85rem; border:0; cursor:pointer; }
        .button.ghost { background:#fff; color:var(--brand); border:1px solid var(--brand); }
        .alert-error { background:#fef2f2; color:#b91c1c; border-radius:10px; padding:10px 12px; font-size:.85rem; margin-bottom:12px; }
        .alert-ok { background:#ecfdf5; color:#047857; border-radius:10px; padding:10px 12px; font-size:.85rem; margin-bottom:12px; }
        .pagination { display:flex; gap:10px; align-items:center; margin-top:18px; font-size:.85rem; }
        .gallery { display:grid; grid-template-columns: 1fr; gap:10px; }
        .gallery img, .gallery video { width:100%; border-radius:12px; background:#eef1f5; }
        table.specs { width:100%; border-collapse:collapse; font-size:.86rem; }
        table.specs th, table.specs td { text-align:right; padding:8px 6px; border-bottom:1px solid #f1f1f1; vertical-align:top; }
        table.specs th { color:var(--muted); font-weight:500; width:35%; }
        .compare-table { width:100%; border-collapse:collapse; font-size:.85rem; background:#fff; }
        .compare-table th, .compare-table td { border:1px solid var(--line); padding:8px; text-align:right; vertical-align:top; }
        .compare-table thead th { background:#f9fafb; }
    </style>
</head>
<body>
<header class="site">
    <strong>{{ config('app.brand.fa') }}</strong>
    <nav>
        <a href="{{ route('catalog.index') }}">فروشگاه</a>
        <a href="{{ route('catalog.compare') }}">مقایسه</a>
        @auth
            <a href="{{ route('panel.redirect') }}">پنل من</a>
        @else
            <a href="{{ route('login') }}">ورود</a>
        @endauth
    </nav>
    <form method="get" action="{{ route('catalog.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="جستجو در محصولات…">
        <button class="button" type="submit">جستجو</button>
    </form>
</header>
<main>
    @if (session('status'))
        <div class="alert-ok">{{ session('status') }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
