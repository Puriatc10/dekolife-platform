<x-layouts.panel :title="'پنل '.$role->labelFa()" :panel="$panel">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">پنل {{ $role->labelFa() }}</h1>
                    <x-ui.badge tone="brand" :label="$role->labelFa()" icon="shield-check" />
                </div>
                <p class="m-0 text-sm text-neutral-600">
                    خوش آمدید، {{ $user?->name }}. آمار و میان‌برهای متناسب با سطح فعال شما (<span class="numeric-ltr font-semibold">/{{ $panel }}</span>) اینجا نمایش داده می‌شود.
                </p>
            </div>
        </div>

        {{-- Real role-scoped counters --}}
        @if ($role === \App\Modules\Identity\Domain\RoleCode::Supplier)
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.stat label="کل محصولات من" :value="$counters['products_total'] ?? 0" icon="package" tone="brand" :href="route('supplier.products.index')" />
                <x-ui.stat label="منتشرشده در فروشگاه" :value="$counters['products_published'] ?? 0" icon="check-circle" tone="success" :href="route('supplier.products.index')" />
                <x-ui.stat label="زیرسفارش در انتظار تأیید" :value="$counters['sub_orders_paid'] ?? 0" icon="clock" tone="warning" :href="route('supplier.sub-orders.index', ['status' => 'paid'])" />
                <x-ui.stat label="زیرسفارش ارسال‌شده" :value="$counters['sub_orders_shipped'] ?? 0" icon="truck" tone="info" :href="route('supplier.sub-orders.index', ['status' => 'shipped'])" />
            </div>

            <x-ui.card title="اقدام‌های سریع تأمین‌کننده">
                <div class="flex flex-wrap gap-2.5">
                    <x-ui.button :href="route('supplier.sub-orders.index')" variant="primary" icon="truck">زیرسفارش‌های من</x-ui.button>
                    <x-ui.button :href="route('supplier.products.index')" variant="secondary" icon="package">محصولات من</x-ui.button>
                    <x-ui.button :href="route('supplier.products.create')" variant="ghost" icon="plus">افزودن محصول جدید</x-ui.button>
                </div>
            </x-ui.card>
        @elseif ($role === \App\Modules\Identity\Domain\RoleCode::Marketer)
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.stat label="کل درخواست‌های معرفی‌شده" :value="$counters['referrals_total'] ?? 0" icon="store" tone="brand" :href="route('marketer.referral')" />
                <x-ui.stat label="فروشگاه‌های تأییدشده" :value="$counters['referrals_approved'] ?? 0" icon="check-circle" tone="success" :href="route('marketer.referral')" />
                <x-ui.stat label="کمیسیون‌های در انتظار" :value="$counters['commissions_pending_count'] ?? 0" icon="clock" tone="warning" :href="route('marketer.commissions.index')" />
                <x-ui.stat label="جمع خالص کمیسیون در انتظار" :value="\App\Shared\PersianFormat::money($counters['commissions_pending_total'] ?? 0)" icon="wallet" tone="accent" :href="route('marketer.commissions.index')" />
            </div>

            <x-ui.card title="اقدام‌های سریع بازاریاب">
                <div class="flex flex-wrap gap-2.5">
                    <x-ui.button :href="route('marketer.referral')" variant="primary" icon="qr-code">لینک و QR معرفی من</x-ui.button>
                    <x-ui.button :href="route('marketer.commissions.index')" variant="secondary" icon="wallet">کمیسیون‌های من</x-ui.button>
                </div>
            </x-ui.card>
        @elseif ($role === \App\Modules\Identity\Domain\RoleCode::Store)
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.stat label="کل سفارش‌ها" :value="$counters['orders_total'] ?? 0" icon="package" tone="brand" :href="route('store.orders.index')" />
                <x-ui.stat label="در انتظار پرداخت" :value="$counters['orders_awaiting_payment'] ?? 0" icon="clock" tone="warning" :href="route('store.orders.index')" />
                <x-ui.stat label="در حال ارسال" :value="$counters['orders_shipped'] ?? 0" icon="truck" tone="info" :href="route('store.orders.index')" />
                <x-ui.stat label="امتیاز فعلی" :value="$counters['points_balance'] ?? 0" icon="award" tone="accent" :href="route('cart.show')" />
            </div>

            <x-ui.card title="اقدام‌های سریع فروشگاه">
                <div class="flex flex-wrap gap-2.5">
                    <x-ui.button :href="route('store.orders.index')" variant="primary" icon="package">سفارش‌های من</x-ui.button>
                    <x-ui.button :href="route('cart.show')" variant="secondary" icon="shopping-cart">سبد خرید</x-ui.button>
                    <x-ui.button :href="route('catalog.index')" variant="ghost" icon="store">مشاهدهٔ قیمت عمده در فروشگاه</x-ui.button>
                </div>
            </x-ui.card>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.stat label="کل سفارش‌ها" :value="$counters['orders_total'] ?? 0" icon="package" tone="brand" :href="route('account.orders.index')" />
                <x-ui.stat label="در انتظار پرداخت" :value="$counters['orders_awaiting_payment'] ?? 0" icon="clock" tone="warning" :href="route('account.orders.index')" />
                <x-ui.stat label="در حال ارسال" :value="$counters['orders_shipped'] ?? 0" icon="truck" tone="info" :href="route('account.orders.index')" />
                <x-ui.stat label="امتیاز فعلی" :value="$counters['points_balance'] ?? 0" icon="award" tone="accent" :href="route('cart.show')" />
            </div>

            <x-ui.card title="اقدام‌های سریع خریدار">
                <div class="flex flex-wrap gap-2.5">
                    <x-ui.button :href="route('account.orders.index')" variant="primary" icon="package">سفارش‌های من</x-ui.button>
                    <x-ui.button :href="route('cart.show')" variant="secondary" icon="shopping-cart">سبد خرید</x-ui.button>
                    <x-ui.button :href="route('catalog.index')" variant="ghost" icon="grid">رفتن به فروشگاه</x-ui.button>
                </div>
            </x-ui.card>
        @endif

        @if ($user && count($user->roleCodes()) > 1)
            <x-ui.card title="تغییر سطح فعال">
                <form method="post" action="{{ route('panel.role.switch') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-[200px] flex-1">
                        <label for="role" class="dk-label mb-1.5 block">سطح کاربری</label>
                        <select id="role" name="role" class="dk-select">
                            @foreach ($user->roleCodes() as $code)
                                <option value="{{ $code }}" @selected($code === $role->value)>{{ \App\Shared\PersianFormat::roleLabel($code) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-ui.button type="submit" variant="primary">اعمال</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.panel>
