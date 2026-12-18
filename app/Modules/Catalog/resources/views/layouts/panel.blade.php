<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'پنل') — {{ config('app.brand.fa') }}</title>
    <style>
        :root { --ink:#111827; --muted:#6b7280; --line:#e5e7eb; --brand:#2563eb; --danger:#b91c1c; }
        * { box-sizing:border-box; }
        body { font-family: Vazirmatn, Tahoma, sans-serif; background:#f7f7f8; margin:0; color:var(--ink); }
        a { color:inherit; text-decoration:none; }
        header { background:#111827; color:#fff; padding:14px 22px; display:flex; gap:16px; align-items:center; flex-wrap:wrap; }
        header nav { display:flex; gap:14px; font-size:.88rem; }
        header .who { margin-inline-start:auto; font-size:.8rem; color:#cbd5e1; }
        main { max-width:1080px; margin:22px auto; padding:0 16px; }
        .card { background:#fff; border-radius:12px; padding:18px; box-shadow:0 1px 3px rgba(0,0,0,.07); margin-bottom:16px; }
        h1 { font-size:1.1rem; margin:0 0 14px; }
        h2 { font-size:.95rem; margin:0 0 10px; }
        label { display:block; font-size:.8rem; color:var(--muted); margin:10px 0 4px; }
        input, select, textarea { width:100%; padding:8px 10px; border:1px solid var(--line); border-radius:8px; font:inherit; background:#fff; }
        textarea { min-height:70px; }
        table { width:100%; border-collapse:collapse; font-size:.85rem; }
        th, td { text-align:right; padding:8px 6px; border-bottom:1px solid #f1f1f1; vertical-align:middle; }
        th { color:var(--muted); font-weight:500; }
        .muted { color:var(--muted); font-size:.8rem; }
        .button { display:inline-block; background:var(--brand); color:#fff; padding:8px 14px; border-radius:8px; font-size:.85rem; border:0; cursor:pointer; }
        .button.ghost { background:#fff; color:var(--brand); border:1px solid var(--brand); }
        .button.danger { background:#fff; color:var(--danger); border:1px solid #fecaca; }
        .row { display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:12px; }
        .alert-error { background:#fef2f2; color:#b91c1c; border-radius:10px; padding:10px 12px; font-size:.85rem; margin-bottom:12px; }
        .alert-ok { background:#ecfdf5; color:#047857; border-radius:10px; padding:10px 12px; font-size:.85rem; margin-bottom:12px; }
        .badge { display:inline-block; font-size:.72rem; padding:2px 8px; border-radius:999px; background:#eef2ff; color:#3730a3; }
        .badge.draft { background:#f3f4f6; color:#4b5563; }
        .badge.archived { background:#fef2f2; color:#b91c1c; }
        .pagination { display:flex; gap:10px; margin-top:14px; font-size:.82rem; }
        .inline-form { display:inline; }
        .actions { display:flex; gap:8px; align-items:center; }
    </style>
</head>
<body>
@php($panel = $panel ?? 'admin')
<header>
    <strong>{{ $panel === 'admin' ? 'پنل مدیریت' : 'پنل تأمین‌کننده' }} — {{ config('app.brand.fa') }}</strong>
    <nav>
        @if ($panel === 'admin')
            <a href="{{ route('admin.dashboard') }}">داشبورد</a>
            <a href="{{ route('admin.catalog.categories.index') }}">دسته‌بندی‌ها</a>
            <a href="{{ route('admin.catalog.brands.index') }}">برندها</a>
            <a href="{{ route('admin.catalog.products.index') }}">محصولات</a>
            <a href="{{ route('admin.merchants.index') }}">تأیید فروشگاه‌ها</a>
            <a href="{{ route('admin.users.index') }}">کاربران</a>
            <a href="{{ route('admin.orders.index') }}">سفارش‌ها</a>
            <a href="{{ route('admin.sub-orders.index') }}">زیرسفارش‌ها</a>
            <a href="{{ route('admin.payments.index') }}">پرداخت‌ها</a>
            <a href="{{ route('admin.refunds.index') }}">بازپرداخت‌ها</a>
            <a href="{{ route('admin.counters.index') }}">شمارنده‌ها</a>
        @else
            <a href="{{ route('supplier.products.index') }}">محصولات من</a>
            <a href="{{ route('supplier.products.create') }}">محصول جدید</a>
            <a href="{{ route('supplier.sub-orders.index') }}">زیرسفارش‌ها</a>
        @endif
        <a href="{{ route('catalog.index') }}">فروشگاه</a>
    </nav>
    <span class="who">{{ auth()->user()?->name }}</span>
</header>
<main>
    @if (session('status'))
        <div class="alert-ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
