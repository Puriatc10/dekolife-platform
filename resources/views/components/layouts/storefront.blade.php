@props([
    'title' => null,
    'description' => null,
])

@php
    $pageTitle = $title ? "{$title} — ".config('app.brand.fa') : config('app.brand.fa').' — بازار مصالح ساختمانی و دکوراسیون';
    $user = auth()->user();
    $activeRole = $user?->activeRoleCode()?->value;
    $canBuy = $activeRole === null || in_array($activeRole, ['consumer', 'store'], true);
    $ordersRoute = $activeRole === 'store' ? 'store.orders.index' : 'account.orders.index';
@endphp
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    <link rel="preload" href="/fonts/vazirmatn/vazirmatn-arabic.woff2" as="font" type="font/woff2" crossorigin>
    @include('partials.pwa')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-neutral-50 text-neutral-700">
<a href="#main-content" class="dk-skip-link">رفتن به محتوای اصلی</a>

{{-- Utility strip (desktop only) --}}
<div class="hidden border-b border-neutral-200 bg-neutral-100 text-xs text-neutral-600 md:block">
    <div class="dk-container flex h-8 items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <span class="inline-flex items-center gap-1.5">
                <x-ui.icon name="truck" :size="13" class="text-brand-600" />
                <span>ارسال به سراسر کشور توسط تأمین‌کنندگان</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <x-ui.icon name="tag" :size="13" class="text-accent-600" />
                <span>قیمت اختصاصی مصرف‌کننده و همکار</span>
            </span>
        </div>
        <div class="flex items-center gap-4">
            @auth
                <span class="inline-flex items-center gap-1.5 font-medium text-neutral-700">
                    <span>سطح فعال:</span>
                    <span class="text-brand-700">{{ \App\Shared\PersianFormat::roleLabel($activeRole ?? 'consumer') }}</span>
                </span>
                @if ($canBuy)
                    <a href="{{ route($ordersRoute) }}" class="text-neutral-600 no-underline hover:text-brand-700">پیگیری سفارش</a>
                @endif
            @else
                <a href="{{ route('merchant.profiles.index') }}" class="text-neutral-600 no-underline hover:text-brand-700">همکاری به عنوان فروشگاه</a>
                <a href="{{ route('login.otp') }}" class="text-neutral-600 no-underline hover:text-brand-700">ورود سریع با موبایل</a>
            @endauth
        </div>
    </div>
</div>

{{-- Sticky primary storefront header --}}
<header class="sticky top-0 z-[var(--z-header)] border-b border-neutral-200 bg-neutral-0 shadow-[var(--shadow-1)]">
    <div class="dk-container flex flex-wrap items-center gap-3 py-3 md:flex-nowrap md:gap-5">
        {{-- Mobile menu toggle --}}
        <button
            type="button"
            data-drawer-open="storefront-mobile-drawer"
            aria-controls="storefront-mobile-drawer"
            aria-expanded="false"
            aria-label="باز کردن منو"
            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-0 text-neutral-800 hover:bg-neutral-50 md:hidden"
        >
            <x-ui.icon name="menu" :size="20" />
        </button>

        {{-- Brand mark --}}
        <a href="{{ route('home') }}" class="inline-flex shrink-0 no-underline" aria-label="{{ config('app.brand.fa') }}، صفحه اصلی">
            <x-ui.logo size="md" />
        </a>

        {{-- Action cluster (ordered end-aligned on desktop, right after logo on mobile) --}}
        <div class="ms-auto flex shrink-0 items-center gap-2 md:order-3 md:ms-0">
            <a href="{{ route('catalog.compare') }}" class="hidden h-11 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-neutral-700 no-underline hover:bg-neutral-100 hover:text-neutral-900 lg:inline-flex">
                <x-ui.icon name="scale" :size="18" />
                <span>مقایسه</span>
            </a>

            @auth
                <a href="{{ route('panel.redirect') }}" class="hidden h-11 items-center gap-1.5 rounded-lg border border-neutral-200 px-3 text-sm font-semibold text-neutral-800 no-underline hover:bg-neutral-50 sm:inline-flex">
                    <x-ui.icon name="user" :size="18" class="text-brand-600" />
                    <span class="max-w-[110px] truncate">{{ $user->name }}</span>
                </a>

                @if ($canBuy)
                    <a href="{{ route('cart.show') }}" class="inline-flex h-11 items-center gap-1.5 rounded-lg bg-brand-50 px-3 text-sm font-semibold text-brand-700 no-underline hover:bg-brand-100" aria-label="سبد خرید">
                        <x-ui.icon name="shopping-cart" :size="18" />
                        <span class="hidden sm:inline">سبد خرید</span>
                    </a>
                @endif

                <form method="post" action="{{ route('logout') }}" class="m-0 inline-flex">
                    @csrf
                    <button type="submit" class="inline-flex h-11 items-center gap-1.5 rounded-lg border border-neutral-200 bg-neutral-0 px-3 text-sm font-medium text-neutral-700 hover:border-neutral-300 hover:bg-neutral-50 hover:text-neutral-900" aria-label="خروج از حساب">
                        <x-ui.icon name="log-out" :size="17" />
                        <span class="hidden lg:inline">خروج</span>
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}" class="inline-flex h-11 items-center gap-1.5 rounded-lg border border-[var(--color-border-control)] bg-neutral-0 px-3 text-sm font-semibold text-neutral-800 no-underline hover:bg-neutral-50">
                    <x-ui.icon name="log-in" :size="17" />
                    <span>ورود</span>
                </a>
                <a href="{{ route('register') }}" class="dk-btn dk-btn-primary hidden sm:inline-flex">
                    ثبت‌نام
                </a>
            @endauth
        </div>

        {{-- Search bar --}}
        <form method="get" action="{{ route('catalog.index') }}" role="search" class="flex w-full items-center gap-2 md:order-2 md:mx-auto md:max-w-xl md:flex-1">
            <label for="site-search" class="sr-only">جستجوی محصول</label>
            <div class="relative flex flex-1 items-center">
                <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-neutral-600">
                    <x-ui.icon name="search" :size="18" />
                </span>
                <input
                    id="site-search"
                    type="search"
                    name="q"
                    value="{{ request('q') }}"
                    placeholder="جستجوی پارکت، کاشی، چسب، برند یا کد کالا…"
                    class="dk-input border-neutral-300 bg-neutral-50 ps-10 focus:bg-neutral-0"
                >
            </div>
            <button type="submit" class="dk-btn dk-btn-primary shrink-0 px-4">
                جستجو
            </button>
        </form>
    </div>

    {{-- Desktop secondary navigation --}}
    <nav aria-label="ناوبری اصلی" class="hidden border-t border-neutral-200 bg-neutral-0 md:block">
        <div class="dk-container flex h-11 items-center gap-1 overflow-x-auto text-sm">
            <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif class="inline-flex h-full items-center gap-1.5 whitespace-nowrap px-3 font-medium no-underline transition {{ request()->routeIs('home') ? 'font-bold text-brand-700' : 'text-neutral-700 hover:text-brand-700' }}">
                <x-ui.icon name="home" :size="15" />
                <span>خانه</span>
            </a>
            <a href="{{ route('catalog.index') }}" @if (request()->routeIs('catalog.index', 'catalog.category')) aria-current="page" @endif class="inline-flex h-full items-center gap-1.5 whitespace-nowrap px-3 font-medium no-underline transition {{ request()->routeIs('catalog.index', 'catalog.category') ? 'font-bold text-brand-700' : 'text-neutral-700 hover:text-brand-700' }}">
                <x-ui.icon name="grid" :size="15" />
                <span>دسته‌بندی و محصولات</span>
            </a>
            <a href="{{ route('catalog.index', ['sort' => 'popular']) }}" class="inline-flex h-full items-center gap-1.5 whitespace-nowrap px-3 font-medium text-neutral-700 no-underline transition hover:text-brand-700">
                <x-ui.icon name="sparkles" :size="15" class="text-accent-600" />
                <span>پرفروش‌ترین‌ها</span>
            </a>
            <a href="{{ route('catalog.index', ['discounted' => 1]) }}" class="inline-flex h-full items-center gap-1.5 whitespace-nowrap px-3 font-medium text-neutral-700 no-underline transition hover:text-brand-700">
                <x-ui.icon name="badge-percent" :size="15" class="text-accent-600" />
                <span>تخفیف‌دارها</span>
            </a>
            <a href="{{ route('catalog.compare') }}" @if (request()->routeIs('catalog.compare')) aria-current="page" @endif class="inline-flex h-full items-center gap-1.5 whitespace-nowrap px-3 font-medium no-underline transition {{ request()->routeIs('catalog.compare') ? 'font-bold text-brand-700' : 'text-neutral-700 hover:text-brand-700' }}">
                <x-ui.icon name="scale" :size="15" />
                <span>مقایسه کالا</span>
            </a>
            @auth
                <a href="{{ route('panel.redirect') }}" class="ms-auto inline-flex h-full items-center gap-1.5 whitespace-nowrap px-3 font-semibold text-brand-700 no-underline hover:text-brand-800">
                    <x-ui.icon name="layout-dashboard" :size="15" />
                    <span>ورود به پنل</span>
                </a>
            @endauth
        </div>
    </nav>
</header>

{{-- Mobile navigation drawer --}}
<div id="storefront-mobile-drawer" hidden class="fixed inset-0 z-[var(--z-drawer)] md:hidden" role="dialog" aria-modal="true" aria-label="منوی فروشگاه">
    <div data-drawer-close class="fixed inset-0 bg-neutral-900/45"></div>
    <div class="relative flex h-full w-72 max-w-[85vw] flex-col bg-neutral-0 shadow-[var(--shadow-4)]">
        <div class="flex items-center justify-between border-b border-neutral-200 px-4 py-3">
            <x-ui.logo size="sm" />
            <button type="button" data-drawer-close aria-label="بستن منو" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-neutral-700 hover:bg-neutral-100">
                <x-ui.icon name="x" :size="20" />
            </button>
        </div>

        <nav class="flex flex-1 flex-col gap-1 overflow-y-auto p-3" aria-label="منوی موبایل">
            <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif class="dk-nav-link">
                <x-ui.icon name="home" :size="18" />
                <span>صفحه اصلی</span>
            </a>
            <a href="{{ route('catalog.index') }}" @if (request()->routeIs('catalog.index', 'catalog.category')) aria-current="page" @endif class="dk-nav-link">
                <x-ui.icon name="grid" :size="18" />
                <span>همهٔ محصولات</span>
            </a>
            <a href="{{ route('catalog.index', ['sort' => 'popular']) }}" class="dk-nav-link">
                <x-ui.icon name="sparkles" :size="18" />
                <span>پرفروش‌ترین‌ها</span>
            </a>
            <a href="{{ route('catalog.index', ['discounted' => 1]) }}" class="dk-nav-link">
                <x-ui.icon name="badge-percent" :size="18" />
                <span>تخفیف‌دارها</span>
            </a>
            <a href="{{ route('catalog.compare') }}" @if (request()->routeIs('catalog.compare')) aria-current="page" @endif class="dk-nav-link">
                <x-ui.icon name="scale" :size="18" />
                <span>مقایسهٔ محصولات</span>
            </a>

            <div class="my-2 border-t border-neutral-200"></div>

            @auth
                <a href="{{ route('panel.redirect') }}" class="dk-nav-link">
                    <x-ui.icon name="layout-dashboard" :size="18" />
                    <span>پنل من ({{ \App\Shared\PersianFormat::roleLabel($activeRole ?? 'consumer') }})</span>
                </a>
                @if ($canBuy)
                    <a href="{{ route('cart.show') }}" class="dk-nav-link">
                        <x-ui.icon name="shopping-cart" :size="18" />
                        <span>سبد خرید</span>
                    </a>
                    <a href="{{ route($ordersRoute) }}" class="dk-nav-link">
                        <x-ui.icon name="package" :size="18" />
                        <span>سفارش‌های من</span>
                    </a>
                @endif
                <a href="{{ route('profile.edit') }}" class="dk-nav-link">
                    <x-ui.icon name="user" :size="18" />
                    <span>پروفایل کاربری</span>
                </a>
            @else
                <a href="{{ route('login') }}" class="dk-nav-link">
                    <x-ui.icon name="log-in" :size="18" />
                    <span>ورود به حساب</span>
                </a>
                <a href="{{ route('login.otp') }}" class="dk-nav-link">
                    <x-ui.icon name="lock" :size="18" />
                    <span>ورود با کد پیامکی</span>
                </a>
                <a href="{{ route('register') }}" class="dk-nav-link">
                    <x-ui.icon name="user" :size="18" />
                    <span>ثبت‌نام</span>
                </a>
            @endauth
        </nav>

        @auth
            <div class="border-t border-neutral-200 p-3">
                <form method="post" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="dk-btn dk-btn-danger w-full">
                        <x-ui.icon name="log-out" :size="17" />
                        <span>خروج از حساب</span>
                    </button>
                </form>
            </div>
        @endauth
    </div>
</div>

{{-- Main content --}}
<main id="main-content" class="dk-container flex-1 py-5 md:py-7">
    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" title="لطفاً موارد زیر را بررسی کنید:" class="mb-4">
            <ul class="m-0 list-disc space-y-0.5 ps-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    {{ $slot }}
</main>

<x-layouts.footer />

{{-- Fixed 5-slot mobile bottom navigation --}}
<nav aria-label="ناوبری پایین موبایل" class="dk-bottom-nav grid grid-cols-5 md:hidden">
    <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>
        <x-ui.icon name="home" :size="19" />
        <span>خانه</span>
    </a>
    <a href="{{ route('catalog.index') }}" @if (request()->routeIs('catalog.index', 'catalog.category')) aria-current="page" @endif>
        <x-ui.icon name="grid" :size="19" />
        <span>دسته‌بندی</span>
    </a>
    <a href="#site-search" onclick="const el=document.getElementById('site-search');if(el){el.focus();el.scrollIntoView({behavior:'smooth',block:'center'});return false;}">
        <x-ui.icon name="search" :size="19" />
        <span>جستجو</span>
    </a>
    <a href="{{ $canBuy ? route('cart.show') : route('catalog.compare') }}" @if (request()->routeIs('cart.show')) aria-current="page" @endif>
        <x-ui.icon :name="$canBuy ? 'shopping-cart' : 'scale'" :size="19" />
        <span>{{ $canBuy ? 'سبد خرید' : 'مقایسه' }}</span>
    </a>
    <a href="{{ auth()->check() ? route('panel.redirect') : route('login') }}" @if (request()->routeIs('panel.*', 'login')) aria-current="page" @endif>
        <x-ui.icon name="user" :size="19" />
        <span>{{ auth()->check() ? 'حساب من' : 'ورود' }}</span>
    </a>
</nav>
</body>
</html>
