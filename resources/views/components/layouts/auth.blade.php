@props([
    'title' => 'حساب کاربری',
    'heading' => null,
    'lead' => null,
])
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ config('app.brand.fa') }}</title>
    <link rel="preload" href="/fonts/vazirmatn/vazirmatn-arabic.woff2" as="font" type="font/woff2" crossorigin>
    @include('partials.pwa')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-neutral-50 text-neutral-700">
<a href="#auth-main" class="dk-skip-link">رفتن به فرم</a>

<div class="grid min-h-screen grid-cols-1 lg:grid-cols-12">
    {{-- Brand architectural side panel (desktop only) --}}
    <aside class="dk-arch-pattern relative hidden flex-col justify-between p-10 text-white lg:col-span-5 lg:flex">
        <div>
            <a href="{{ route('home') }}" class="inline-flex no-underline" aria-label="{{ config('app.brand.fa') }}، صفحه اصلی">
                <x-ui.logo variant="light" size="lg" />
            </a>
        </div>

        <div class="flex max-w-md flex-col gap-5">
            <h2 class="m-0 text-3xl font-extrabold leading-snug text-white">
                تأمین شفاف مصالح ساختمانی برای فروشگاه‌ها، نصاب‌ها و خریداران
            </h2>
            <p class="m-0 text-sm leading-loose text-brand-100">
                با ورود به دکولایف، قیمت متناسب با سطح کاربری شما، موجودی لحظه‌ای تأمین‌کنندگان،
                سبد خرید و پیگیری ارسال با بارنامه در یک جا در دسترس است.
            </p>
            <ul class="m-0 flex list-none flex-col gap-3 p-0 text-sm text-brand-50">
                <li class="flex items-center gap-2.5">
                    <x-ui.icon name="check-circle" :size="18" class="text-accent-300" />
                    <span>قیمت اختصاصی همکار و مصرف‌کننده روی یک کاتالوگ</span>
                </li>
                <li class="flex items-center gap-2.5">
                    <x-ui.icon name="check-circle" :size="18" class="text-accent-300" />
                    <span>تفکیک زیرسفارش به ازای هر تأمین‌کننده</span>
                </li>
                <li class="flex items-center gap-2.5">
                    <x-ui.icon name="check-circle" :size="18" class="text-accent-300" />
                    <span>امتیاز خرید و تخفیف پلکانی فاکتور بعدی</span>
                </li>
            </ul>
        </div>

        <div class="flex items-center justify-between text-xs text-brand-100">
            <span>{{ config('app.brand.fa') }}</span>
            <a href="{{ route('catalog.index') }}" class="font-semibold text-white underline hover:text-accent-200">
                مرور فروشگاه بدون ورود
            </a>
        </div>
    </aside>

    {{-- Form column --}}
    <main id="auth-main" class="flex flex-col items-center justify-center p-4 py-8 sm:p-8 lg:col-span-7">
        <div class="w-full max-w-md space-y-6">
            <div class="flex items-center justify-between lg:hidden">
                <a href="{{ route('home') }}" class="inline-flex no-underline" aria-label="{{ config('app.brand.fa') }}، صفحه اصلی">
                    <x-ui.logo size="md" />
                </a>
                <a href="{{ route('catalog.index') }}" class="text-sm font-semibold text-brand-700 no-underline hover:underline">
                    فروشگاه
                </a>
            </div>

            <div class="dk-card p-6 sm:p-8">
                @if ($heading)
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900">{{ $heading }}</h1>
                @endif
                @if ($lead)
                    <div class="mt-2 text-sm leading-relaxed text-neutral-600">{{ $lead }}</div>
                @endif

                <div class="mt-5 space-y-4">
                    @if (session('status'))
                        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
                    @endif

                    @if (session('debug_code'))
                        <x-ui.alert tone="warning" title="کد آزمایشی (فقط محیط توسعه)">
                            <strong class="numeric-ltr text-base tracking-widest">{{ session('debug_code') }}</strong>
                        </x-ui.alert>
                    @endif

                    @if ($errors->any())
                        <x-ui.alert tone="danger">
                            <ul class="m-0 list-disc space-y-0.5 ps-4">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </x-ui.alert>
                    @endif

                    {{ $slot }}
                </div>
            </div>

            <div class="text-center text-xs text-neutral-600">
                <a href="{{ route('home') }}" class="text-neutral-600 no-underline hover:text-brand-700">بازگشت به صفحه اصلی {{ config('app.brand.fa') }}</a>
            </div>
        </div>
    </main>
</div>
</body>
</html>
