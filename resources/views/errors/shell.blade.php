<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} — {{ $title }} — {{ config('app.brand.fa', 'دکولایف') }}</title>
    <link rel="preload" href="/fonts/vazirmatn/vazirmatn-arabic.woff2" as="font" type="font/woff2" crossorigin>
    <style>
        @font-face {
            font-family: 'Vazirmatn';
            font-style: normal;
            font-weight: 100 900;
            font-display: swap;
            src: url('/fonts/vazirmatn/vazirmatn-arabic.woff2') format('woff2');
        }
        :root {
            --brand-600: #1b715e;
            --brand-700: #175a4c;
            --brand-50: #eff8f5;
            --brand-200: #afddcf;
            --neutral-0: #ffffff;
            --neutral-50: #f7f8fa;
            --neutral-200: #e4e6eb;
            --neutral-600: #5a616e;
            --neutral-700: #3f4550;
            --neutral-900: #171b21;
            --border-control: #888e99;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            font-family: 'Vazirmatn', system-ui, sans-serif;
            background-color: var(--neutral-50);
            color: var(--neutral-700);
            line-height: 1.75;
        }
        .err-header {
            background: var(--neutral-0);
            border-bottom: 1px solid var(--neutral-200);
            padding: 14px 20px;
        }
        .err-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--neutral-900);
            font-weight: 800;
            font-size: 1.05rem;
        }
        .err-main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }
        .err-card {
            width: 100%;
            max-width: 500px;
            background: var(--neutral-0);
            border: 1px solid var(--neutral-200);
            border-radius: 16px;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(23, 27, 33, 0.06);
        }
        .err-code {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 18px;
            border-radius: 999px;
            background: var(--brand-50);
            border: 1px solid var(--brand-200);
            color: var(--brand-700);
            font-size: 1.25rem;
            font-weight: 800;
            margin-bottom: 16px;
            font-variant-numeric: tabular-nums;
        }
        h1 {
            margin: 0 0 10px;
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--neutral-900);
            line-height: 1.4;
        }
        p {
            margin: 0 auto 24px;
            max-width: 38ch;
            font-size: 0.92rem;
            color: var(--neutral-600);
        }
        .err-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }
        .err-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 20px;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid transparent;
        }
        .err-btn-primary {
            background: var(--brand-600);
            color: #fff;
        }
        .err-btn-primary:hover { background: var(--brand-700); }
        .err-btn-secondary {
            background: var(--neutral-0);
            color: var(--neutral-900);
            border-color: var(--border-control);
        }
        .err-btn-secondary:hover { background: var(--neutral-50); }
        .err-footer {
            text-align: center;
            padding: 14px 16px;
            font-size: 0.78rem;
            color: var(--neutral-600);
            border-top: 1px solid var(--neutral-200);
            background: var(--neutral-0);
        }
    </style>
</head>
<body>
<header class="err-header">
    <a href="/" class="err-brand">
        <svg width="32" height="32" viewBox="0 0 36 36" fill="none" aria-hidden="true">
            <rect width="36" height="36" rx="9" fill="#1B715E"/>
            <path d="M10 10h9v7h-9z" fill="#FFFFFF" fill-opacity="0.95"/>
            <path d="M21 10h5v16h-5z" fill="#F1CE95"/>
            <path d="M10 19h9v7h-9z" fill="#FFFFFF" fill-opacity="0.72"/>
        </svg>
        <span>{{ config('app.brand.fa', 'دکولایف') }}</span>
    </a>
</header>

<main class="err-main">
    <section class="err-card" role="alert">
        <div class="err-code">{{ $codeFa }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <div class="err-actions">
            <a href="/" class="err-btn err-btn-primary">بازگشت به صفحه اصلی</a>
            <a href="/catalog" class="err-btn err-btn-secondary">مشاهده فروشگاه</a>
        </div>
    </section>
</main>

<footer class="err-footer">
    {{ config('app.brand.fa', 'دکولایف') }} — بازار تخصصی مصالح ساختمانی و دکوراسیون
</footer>
</body>
</html>
