<x-layouts.storefront title="سبد خرید و تکمیل سفارش">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">سبد خرید</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">
                    قیمت هر قلم برای سطح فعال شما «{{ \App\Shared\PersianFormat::roleLabel($quote['buyer_role_code']) }}» محاسبه شده است؛
                    مبلغ نهایی هنگام ثبت سفارش دوباره در سرور بررسی می‌شود.
                </p>
            </div>

            <div class="inline-flex shrink-0 items-center gap-2 rounded-xl border border-accent-200 bg-accent-50 px-3.5 py-2 text-xs text-accent-900">
                <x-ui.icon name="award" :size="16" class="text-accent-700" />
                <span>
                    امتیاز شما: <strong class="tabular-nums" data-value="{{ number_format($pointsBalance) }}">{{ \App\Shared\PersianFormat::number($pointsBalance) }}</strong>
                    — تخفیف فاکتور بعدی:
                    <strong>{{ $tierPercent > 0 ? \App\Shared\PersianFormat::percent($tierPercent) : 'ندارد' }}</strong>
                </span>
            </div>
        </div>

        @if ($quote['lines'] === [])
            <x-ui.card>
                <x-ui.empty-state
                    icon="shopping-cart"
                    title="سبد خرید شما خالی است"
                    description="برای افزودن کالا و مشاهدهٔ قیمت سطح کاربری خود به فروشگاه سر بزنید."
                >
                    <x-ui.button :href="route('catalog.index')" variant="primary" icon="grid">رفتن به فروشگاه</x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                {{-- Items + Address Column --}}
                <div class="space-y-5 lg:col-span-8">
                    {{-- Desktop table --}}
                    <div class="hidden md:block">
                        <x-ui.table caption="اقلام سبد خرید">
                            <thead>
                            <tr>
                                <th>محصول</th>
                                <th>SKU</th>
                                <th class="dk-num">قیمت واحد (تومان)</th>
                                <th>تعداد</th>
                                <th class="dk-num">جمع خط (تومان)</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($quote['lines'] as $line)
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            @if (! empty($line['cover_image']))
                                                <img
                                                    src="{{ $line['cover_image']['url'] }}"
                                                    alt="{{ $line['cover_image']['alt'] }}"
                                                    width="{{ $line['cover_image']['width'] }}"
                                                    height="{{ $line['cover_image']['height'] }}"
                                                    loading="lazy"
                                                    decoding="async"
                                                    class="h-12 w-12 shrink-0 rounded-lg border border-neutral-200 object-cover"
                                                >
                                            @else
                                                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-400" aria-hidden="true">
                                                    <x-ui.icon name="package" :size="20" />
                                                </span>
                                            @endif
                                            <div class="min-w-0">
                                                <div class="font-semibold text-neutral-900">{{ $line['product_title'] }}</div>
                                                @if ($line['variant_title'])
                                                    <div class="mt-0.5 text-xs text-neutral-600">{{ $line['variant_title'] }}</div>
                                                @endif
                                                @if ($line['price_missing'])
                                                    <div class="mt-1 text-xs font-semibold text-[var(--color-danger-text)]">قیمت این سطح ثبت نشده است.</div>
                                                @elseif ($line['is_price_fallback'])
                                                    <div class="mt-1 text-xs text-neutral-600">قیمت اختصاصی این سطح ثبت نشده؛ قیمت پیش‌فرض نمایش داده می‌شود.</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="numeric-ltr text-xs text-neutral-700">{{ $line['sku'] }}</span></td>
                                    <td class="dk-num">
                                        <x-ui.price :amount="(int) $line['resolved_unit_amount']" :unit="false" size="sm" />
                                    </td>
                                    <td>
                                        <form method="post" action="{{ route('cart.items.update', $line['cart_item_id']) }}" class="flex items-center gap-1.5">
                                            @csrf
                                            @method('PATCH')
                                            <input name="quantity" type="number" min="0" max="99" value="{{ $line['quantity'] }}" aria-label="تعداد {{ $line['product_title'] }}" class="dk-input min-h-9 w-16 px-2 py-1 text-center text-sm tabular-nums">
                                            <x-ui.button type="submit" variant="secondary" size="sm">به‌روزرسانی</x-ui.button>
                                        </form>
                                        <div class="mt-1 text-xs text-neutral-600 tabular-nums">موجودی: {{ \App\Shared\PersianFormat::number((int) ($line['available'] ?? 0)) }} عدد</div>
                                    </td>
                                    <td class="dk-num">
                                        <x-ui.price :amount="(int) $line['line_subtotal_amount']" :unit="false" size="sm" />
                                    </td>
                                    <td>
                                        <form method="post" action="{{ route('cart.items.destroy', $line['cart_item_id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" variant="danger" size="sm" icon="trash">حذف</x-ui.button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </x-ui.table>
                    </div>

                    {{-- Mobile stacked cards --}}
                    <div class="space-y-3 md:hidden">
                        @foreach ($quote['lines'] as $line)
                            <div class="dk-card space-y-3 p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="flex min-w-0 items-start gap-3">
                                        @if (! empty($line['cover_image']))
                                            <img
                                                src="{{ $line['cover_image']['url'] }}"
                                                alt="{{ $line['cover_image']['alt'] }}"
                                                width="{{ $line['cover_image']['width'] }}"
                                                height="{{ $line['cover_image']['height'] }}"
                                                loading="lazy"
                                                decoding="async"
                                                class="h-12 w-12 shrink-0 rounded-lg border border-neutral-200 object-cover"
                                            >
                                        @else
                                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-400" aria-hidden="true">
                                                <x-ui.icon name="package" :size="20" />
                                            </span>
                                        @endif
                                        <div class="min-w-0">
                                            <h2 class="m-0 text-sm font-bold text-neutral-900">{{ $line['product_title'] }}</h2>
                                            @if ($line['variant_title'])
                                                <p class="m-0 mt-0.5 text-xs text-neutral-600">{{ $line['variant_title'] }}</p>
                                            @endif
                                            <p class="m-0 mt-1 text-xs text-neutral-600">
                                                کد: <span class="numeric-ltr">{{ $line['sku'] }}</span>
                                                <span class="mx-1">·</span>
                                                موجودی: <span class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) ($line['available'] ?? 0)) }}</span> عدد
                                            </p>
                                        </div>
                                    </div>
                                    <form method="post" action="{{ route('cart.items.destroy', $line['cart_item_id']) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" aria-label="حذف {{ $line['product_title'] }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-[var(--color-danger-border)] bg-[var(--color-danger-bg)] text-[var(--color-danger-text)]">
                                            <x-ui.icon name="trash" :size="16" />
                                        </button>
                                    </form>
                                </div>

                                @if ($line['price_missing'])
                                    <x-ui.alert tone="danger">قیمت این سطح ثبت نشده است.</x-ui.alert>
                                @elseif ($line['is_price_fallback'])
                                    <p class="m-0 text-xs text-neutral-600">قیمت اختصاصی این سطح ثبت نشده؛ قیمت پیش‌فرض نمایش داده می‌شود.</p>
                                @endif

                                <div class="flex items-center justify-between gap-3 border-t border-neutral-200 pt-3">
                                    <div class="text-xs text-neutral-600">
                                        <div>قیمت واحد</div>
                                        <x-ui.price :amount="(int) $line['resolved_unit_amount']" size="sm" />
                                    </div>
                                    <div class="text-end text-xs text-neutral-600">
                                        <div>جمع خط</div>
                                        <x-ui.price :amount="(int) $line['line_subtotal_amount']" size="sm" />
                                    </div>
                                </div>

                                <form method="post" action="{{ route('cart.items.update', $line['cart_item_id']) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <label for="m-qty-{{ $line['cart_item_id'] }}" class="text-xs font-semibold text-neutral-700">تعداد</label>
                                    <input id="m-qty-{{ $line['cart_item_id'] }}" name="quantity" type="number" min="0" max="99" value="{{ $line['quantity'] }}" class="dk-input min-h-10 w-20 text-center tabular-nums">
                                    <x-ui.button type="submit" variant="secondary" size="sm" class="flex-1">به‌روزرسانی</x-ui.button>
                                </form>
                            </div>
                        @endforeach
                    </div>

                    {{-- Delivery Address Form --}}
                    <x-ui.card title="نشانی تحویل" subtitle="فیلدهای ستاره‌دار الزامی‌اند و روی سفارش ذخیره می‌شوند.">
                        <form id="checkout-form" method="post" action="{{ route('checkout.place') }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="quote_hash" value="{{ $quote['quote_hash'] }}">
                            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <x-ui.input name="receiver_name" label="نام گیرنده" maxlength="160" autocomplete="name" required />
                                <x-ui.input name="receiver_mobile" label="شماره موبایل گیرنده" inputmode="numeric" maxlength="32" dir="ltr" placeholder="09123456789" autocomplete="tel" required />
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <x-ui.input name="province" label="استان" maxlength="120" required />
                                <x-ui.input name="city" label="شهر" maxlength="120" required />
                                <x-ui.input name="postal_code" label="کد پستی" inputmode="numeric" maxlength="20" dir="ltr" autocomplete="postal-code" required />
                            </div>

                            <x-ui.input name="address" label="نشانی (خیابان، پلاک، واحد)" maxlength="1000" autocomplete="street-address" required />

                            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 lg:hidden">
                                <x-ui.button type="submit" variant="primary" size="lg" class="w-full" icon="credit-card">
                                    ثبت سفارش و رفتن به پرداخت
                                </x-ui.button>
                            </div>
                        </form>
                    </x-ui.card>
                </div>

                {{-- Sticky Summary Column --}}
                <aside class="lg:col-span-4">
                    <div class="dk-card space-y-4 p-5 lg:sticky lg:top-28">
                        <h2 class="m-0 text-base font-extrabold text-neutral-900">خلاصهٔ سفارش</h2>

                        <dl class="m-0 space-y-2.5 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-neutral-600">جمع کالاها</dt>
                                <dd class="m-0"><x-ui.price :amount="(int) $quote['subtotal_amount']" size="sm" /></dd>
                            </div>

                            @if ((int) $quote['discount_amount'] > 0)
                                <div class="flex items-center justify-between gap-2 text-accent-800">
                                    <dt>تخفیف سطح امتیاز ({{ \App\Shared\PersianFormat::percent(intdiv((int) $quote['loyalty_basis_points'], 100)) }})</dt>
                                    <dd class="m-0 font-bold" data-amount="{{ number_format((int) $quote['discount_amount']) }}">
                                        <span class="inline-flex items-baseline gap-0.5 tabular-nums"><span aria-hidden="true">−</span><span>{{ \App\Shared\PersianFormat::number((int) $quote['discount_amount']) }}</span></span>&nbsp;<span class="dk-price-unit text-accent-800">تومان</span>
                                    </dd>
                                </div>
                            @endif

                            <div class="flex items-center justify-between gap-2 border-t border-neutral-200 pt-3">
                                <dt class="font-bold text-neutral-900">مبلغ قابل پرداخت</dt>
                                <dd class="m-0"><x-ui.price :amount="(int) $quote['total_amount']" size="lg" /></dd>
                            </div>
                        </dl>

                        <x-ui.button type="submit" form="checkout-form" variant="primary" size="lg" icon="credit-card" class="hidden w-full lg:inline-flex">
                            ثبت سفارش و رفتن به پرداخت
                        </x-ui.button>

                        <x-ui.button :href="route('catalog.index')" variant="ghost" size="sm" class="w-full">
                            ادامهٔ خرید در فروشگاه
                        </x-ui.button>

                        <p class="m-0 text-xs leading-relaxed text-neutral-600">
                            پس از ثبت سفارش، موجودی کالا به مدت ۲۰ دقیقه رزرو می‌شود تا پرداخت را تکمیل کنید.
                        </p>
                    </div>
                </aside>
            </div>
        @endif
    </div>
</x-layouts.storefront>
