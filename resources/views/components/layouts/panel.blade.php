@props([
    'title' => 'پنل کاربری',
    'panel' => null,
])

@php
    $user = auth()->user();
    $roleCode = $user?->activeRoleCode()?->value ?? 'consumer';
    $resolvedPanel = $panel ?? (request()->is('admin*') ? 'admin' : ($roleCode === 'consumer' ? 'account' : $roleCode));
    $isAdmin = $resolvedPanel === 'admin';
    $panelTitle = match ($resolvedPanel) {
        'admin' => 'پنل مدیریت',
        'supplier' => 'پنل تأمین‌کننده',
        'store' => 'پنل فروشگاه',
        'marketer' => 'پنل بازاریاب',
        default => 'پنل خریدار',
    };

    $navGroups = match ($resolvedPanel) {
        'admin' => [
            [
                'heading' => 'میزکار و کاربران',
                'items' => [
                    ['label' => 'داشبورد', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'layout-dashboard'],
                    ['label' => 'تأیید فروشگاه‌ها', 'route' => 'admin.merchants.index', 'active' => 'admin.merchants.*', 'icon' => 'store'],
                    ['label' => 'کاربران', 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'icon' => 'users'],
                ],
            ],
            [
                'heading' => 'کاتالوگ',
                'items' => [
                    ['label' => 'محصولات', 'route' => 'admin.catalog.products.index', 'active' => 'admin.catalog.products.*', 'icon' => 'package'],
                    ['label' => 'دسته‌بندی‌ها', 'route' => 'admin.catalog.categories.index', 'active' => 'admin.catalog.categories.*', 'icon' => 'layers'],
                    ['label' => 'برندها', 'route' => 'admin.catalog.brands.index', 'active' => 'admin.catalog.brands.*', 'icon' => 'tag'],
                ],
            ],
            [
                'heading' => 'فروش و مالی',
                'items' => [
                    ['label' => 'سفارش‌ها', 'route' => 'admin.orders.index', 'active' => 'admin.orders.*', 'icon' => 'list-ordered'],
                    ['label' => 'زیرسفارش‌ها', 'route' => 'admin.sub-orders.index', 'active' => 'admin.sub-orders.*', 'icon' => 'truck'],
                    ['label' => 'پرداخت‌ها', 'route' => 'admin.payments.index', 'active' => 'admin.payments.*', 'icon' => 'credit-card'],
                    ['label' => 'بازپرداخت‌ها', 'route' => 'admin.refunds.index', 'active' => 'admin.refunds.*', 'icon' => 'rotate-ccw'],
                    ['label' => 'شمارنده‌ها', 'route' => 'admin.counters.index', 'active' => 'admin.counters.*', 'icon' => 'bar-chart'],
                ],
            ],
        ],
        'supplier' => [
            [
                'heading' => 'مدیریت تأمین‌کننده',
                'items' => [
                    ['label' => 'داشبورد', 'route' => 'panel.supplier', 'active' => 'panel.supplier', 'icon' => 'layout-dashboard'],
                    ['label' => 'زیرسفارش‌های من', 'route' => 'supplier.sub-orders.index', 'active' => 'supplier.sub-orders.*', 'icon' => 'truck'],
                    ['label' => 'محصولات من', 'route' => 'supplier.products.index', 'active' => 'supplier.products.index|supplier.products.edit', 'icon' => 'package'],
                    ['label' => 'محصول جدید', 'route' => 'supplier.products.create', 'active' => 'supplier.products.create', 'icon' => 'plus'],
                ],
            ],
            [
                'heading' => 'حساب کاربری',
                'items' => [
                    ['label' => 'ویرایش پروفایل', 'route' => 'profile.edit', 'active' => 'profile.*', 'icon' => 'user'],
                    ['label' => 'پروفایل کسب‌وکار', 'route' => 'merchant.profiles.index', 'active' => 'merchant.*', 'icon' => 'store'],
                ],
            ],
        ],
        'marketer' => [
            [
                'heading' => 'بازاریابی و فروش',
                'items' => [
                    ['label' => 'داشبورد', 'route' => 'panel.marketer', 'active' => 'panel.marketer', 'icon' => 'layout-dashboard'],
                    ['label' => 'لینک و QR معرفی', 'route' => 'marketer.referral', 'active' => 'marketer.referral', 'icon' => 'qr-code'],
                    ['label' => 'کمیسیون‌های من', 'route' => 'marketer.commissions.index', 'active' => 'marketer.commissions.*', 'icon' => 'wallet'],
                ],
            ],
            [
                'heading' => 'حساب کاربری',
                'items' => [
                    ['label' => 'ویرایش پروفایل', 'route' => 'profile.edit', 'active' => 'profile.*', 'icon' => 'user'],
                    ['label' => 'ثبت درخواست همکار', 'route' => 'merchant.profiles.index', 'active' => 'merchant.*', 'icon' => 'store'],
                ],
            ],
        ],
        'store' => [
            [
                'heading' => 'خرید همکار',
                'items' => [
                    ['label' => 'داشبورد فروشگاه', 'route' => 'panel.store', 'active' => 'panel.store', 'icon' => 'layout-dashboard'],
                    ['label' => 'سفارش‌های من', 'route' => 'store.orders.index', 'active' => 'store.orders.*', 'icon' => 'package'],
                    ['label' => 'سبد خرید', 'route' => 'cart.show', 'active' => 'cart.*', 'icon' => 'shopping-cart'],
                ],
            ],
            [
                'heading' => 'حساب و کسب‌وکار',
                'items' => [
                    ['label' => 'ویرایش پروفایل', 'route' => 'profile.edit', 'active' => 'profile.*', 'icon' => 'user'],
                    ['label' => 'درخواست‌های فروشگاه', 'route' => 'merchant.profiles.index', 'active' => 'merchant.*', 'icon' => 'store'],
                ],
            ],
        ],
        default => [
            [
                'heading' => 'حساب من',
                'items' => [
                    ['label' => 'خلاصه حساب', 'route' => 'panel.consumer', 'active' => 'panel.consumer', 'icon' => 'layout-dashboard'],
                    ['label' => 'سفارش‌های من', 'route' => 'account.orders.index', 'active' => 'account.orders.*', 'icon' => 'package'],
                    ['label' => 'سبد خرید', 'route' => 'cart.show', 'active' => 'cart.*', 'icon' => 'shopping-cart'],
                    ['label' => 'ویرایش پروفایل', 'route' => 'profile.edit', 'active' => 'profile.*', 'icon' => 'user'],
                    ['label' => 'درخواست فروشگاه/تأمین‌کننده', 'route' => 'merchant.profiles.index', 'active' => 'merchant.*', 'icon' => 'store'],
                ],
            ],
        ],
    };

    $roleCodes = $user ? $user->roleCodes() : [];
@endphp
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ $panelTitle }} {{ config('app.brand.fa') }}</title>
    <link rel="preload" href="/fonts/vazirmatn/vazirmatn-arabic.woff2" as="font" type="font/woff2" crossorigin>
    @unless ($isAdmin)
        @include('partials.pwa')
    @endunless
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-neutral-50 text-neutral-700">
<a href="#panel-main" class="dk-skip-link">رفتن به محتوای اصلی</a>

<div class="dk-panel-shell">
    {{-- Desktop fixed/sticky sidebar --}}
    <aside class="dk-sidebar hidden flex-col lg:sticky lg:top-0 lg:flex lg:h-screen" aria-label="منوی پنل">
        <div class="flex h-[var(--header-height)] items-center justify-between gap-2 border-b border-neutral-200 px-4">
            <a href="{{ route('home') }}" class="inline-flex shrink-0 no-underline" aria-label="{{ config('app.brand.fa') }}، صفحه اصلی">
                <x-ui.logo size="sm" />
            </a>
            <span class="dk-badge dk-badge-brand shrink-0 text-[11px]">{{ $panelTitle }}</span>
        </div>

        <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
            @foreach ($navGroups as $group)
                <div>
                    <div class="mb-1.5 px-3 text-[11px] font-bold text-neutral-600">{{ $group['heading'] }}</div>
                    <div class="space-y-0.5">
                        @foreach ($group['items'] as $item)
                            @php
                                $patterns = explode('|', $item['active']);
                                $isActive = request()->routeIs(...$patterns);
                            @endphp
                            <a href="{{ route($item['route']) }}" @if ($isActive) aria-current="page" @endif class="dk-nav-link">
                                <x-ui.icon :name="$item['icon']" :size="18" />
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="border-t border-neutral-200 pt-3">
                <a href="{{ route('catalog.index') }}" class="dk-nav-link">
                    <x-ui.icon name="external-link" :size="17" />
                    <span>مشاهدهٔ فروشگاه</span>
                </a>
                @if ($user?->isAdmin() && ! $isAdmin)
                    <a href="{{ route('admin.dashboard') }}" class="dk-nav-link">
                        <x-ui.icon name="shield-check" :size="17" />
                        <span>پنل مدیریت</span>
                    </a>
                @endif
            </div>
        </nav>

        <div class="space-y-3 border-t border-neutral-200 p-4">
            @if (count($roleCodes) > 1 && ! $isAdmin)
                <form method="post" action="{{ route('panel.role.switch') }}" class="space-y-2">
                    @csrf
                    <label for="sidebar-role" class="block text-xs font-semibold text-neutral-700">تغییر سطح فعال</label>
                    <div class="flex gap-2">
                        <select id="sidebar-role" name="role" class="dk-select min-h-9 py-1 text-xs">
                            @foreach ($roleCodes as $code)
                                <option value="{{ $code }}" @selected($code === $roleCode)>{{ \App\Shared\PersianFormat::roleLabel($code) }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="dk-btn dk-btn-secondary dk-btn-sm shrink-0">اعمال</button>
                    </div>
                </form>
            @endif

            @auth
                <form method="post" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="dk-btn dk-btn-danger dk-btn-sm w-full">
                        <x-ui.icon name="log-out" :size="16" />
                        <span>خروج از حساب</span>
                    </button>
                </form>
            @endauth
        </div>
    </aside>

    {{-- Mobile panel drawer --}}
    <div id="panel-mobile-drawer" hidden class="fixed inset-0 z-[var(--z-drawer)] lg:hidden" role="dialog" aria-modal="true" aria-label="منوی پنل">
        <div data-drawer-close class="fixed inset-0 bg-neutral-900/45"></div>
        <div class="relative flex h-full w-72 max-w-[85vw] flex-col bg-neutral-0 shadow-[var(--shadow-4)]">
            <div class="flex items-center justify-between border-b border-neutral-200 px-4 py-3">
                <div class="flex items-center gap-2">
                    <x-ui.logo size="sm" />
                    <span class="dk-badge dk-badge-brand text-[11px]">{{ $panelTitle }}</span>
                </div>
                <button type="button" data-drawer-close aria-label="بستن منو" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-neutral-700 hover:bg-neutral-100">
                    <x-ui.icon name="x" :size="20" />
                </button>
            </div>

            <nav class="flex-1 space-y-4 overflow-y-auto px-3 py-4">
                @foreach ($navGroups as $group)
                    <div>
                        <div class="mb-1.5 px-3 text-[11px] font-bold text-neutral-600">{{ $group['heading'] }}</div>
                        <div class="space-y-0.5">
                            @foreach ($group['items'] as $item)
                                @php
                                    $patterns = explode('|', $item['active']);
                                    $isActive = request()->routeIs(...$patterns);
                                @endphp
                                <a href="{{ route($item['route']) }}" @if ($isActive) aria-current="page" @endif class="dk-nav-link">
                                    <x-ui.icon :name="$item['icon']" :size="18" />
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="border-t border-neutral-200 pt-3">
                    <a href="{{ route('catalog.index') }}" class="dk-nav-link">
                        <x-ui.icon name="external-link" :size="17" />
                        <span>مشاهدهٔ فروشگاه</span>
                    </a>
                </div>
            </nav>

            <div class="space-y-3 border-t border-neutral-200 p-4">
                @if (count($roleCodes) > 1 && ! $isAdmin)
                    <form method="post" action="{{ route('panel.role.switch') }}" class="space-y-2">
                        @csrf
                        <label for="drawer-role" class="block text-xs font-semibold text-neutral-700">تغییر سطح فعال</label>
                        <div class="flex gap-2">
                            <select id="drawer-role" name="role" class="dk-select min-h-9 py-1 text-xs">
                                @foreach ($roleCodes as $code)
                                    <option value="{{ $code }}" @selected($code === $roleCode)>{{ \App\Shared\PersianFormat::roleLabel($code) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="dk-btn dk-btn-secondary dk-btn-sm shrink-0">اعمال</button>
                        </div>
                    </form>
                @endif

                @auth
                    <form method="post" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="dk-btn dk-btn-danger dk-btn-sm w-full">
                            <x-ui.icon name="log-out" :size="16" />
                            <span>خروج از حساب</span>
                        </button>
                    </form>
                @endauth
            </div>
        </div>
    </div>

    {{-- Right/left content column --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-[var(--z-header)] flex min-h-[var(--header-height)] flex-wrap items-center gap-3 border-b border-neutral-200 bg-neutral-0 px-4 py-2.5 md:px-6">
            <button
                type="button"
                data-drawer-open="panel-mobile-drawer"
                aria-controls="panel-mobile-drawer"
                aria-expanded="false"
                aria-label="باز کردن منوی پنل"
                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-0 text-neutral-800 hover:bg-neutral-50 lg:hidden"
            >
                <x-ui.icon name="menu" :size="20" />
            </button>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="truncate text-sm font-bold text-neutral-900 md:text-base">{{ $panelTitle }}</span>
                    @if ($isAdmin)
                        <x-ui.badge :tone="app()->environment('production') ? 'danger' : 'warning'" :label="app()->environment('production') ? 'محیط عملیاتی' : 'محیط آزمایشی'" icon="shield-check" />
                    @endif
                </div>
                @auth
                    <div class="truncate text-xs text-neutral-600">
                        @if ($resolvedPanel !== 'account')
                            {{ $user->name }}
                            <span class="mx-1 text-neutral-400">·</span>
                        @endif
                        <span class="hidden sm:inline">سطح فعال: </span><span>{{ \App\Shared\PersianFormat::roleLabel($roleCode) }}</span>
                    </div>
                @endauth
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <a href="{{ route('catalog.index') }}" class="dk-btn dk-btn-secondary dk-btn-sm hidden sm:inline-flex">
                    <x-ui.icon name="store" :size="15" />
                    <span>فروشگاه</span>
                </a>
                @auth
                    <form method="post" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" data-logout class="dk-btn dk-btn-danger dk-btn-sm">
                            <x-ui.icon name="log-out" :size="15" />
                            <span>خروج</span>
                        </button>
                    </form>
                @endauth
            </div>
        </header>

        <main id="panel-main" class="min-w-0 flex-1 p-4 md:p-6">
            <div class="mx-auto max-w-6xl space-y-5">
                @if (session('status'))
                    <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
                @endif

                @if (session('debug_code'))
                    <x-ui.alert tone="warning" title="کد آزمایشی (فقط محیط توسعه)">
                        <strong class="numeric-ltr text-base tracking-widest">{{ session('debug_code') }}</strong>
                    </x-ui.alert>
                @endif

                @if ($errors->any())
                    <x-ui.alert tone="danger" title="لطفاً خطاهای زیر را برطرف کنید:">
                        <ul class="m-0 list-disc space-y-0.5 ps-4">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-ui.alert>
                @endif

                {{ $slot }}
            </div>
        </main>

        <footer class="border-t border-neutral-200 bg-neutral-0 px-4 py-3 text-xs text-neutral-600 md:px-6">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
                <span>{{ config('app.brand.fa') }} — {{ $panelTitle }}</span>
                <span>همهٔ مبالغ به تومان و زمان‌ها به وقت تهران است.</span>
            </div>
        </footer>
    </div>
</div>
</body>
</html>
