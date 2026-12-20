<x-layouts.panel title="سفارش‌های من">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">سفارش‌های من</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">وضعیت هر سفارش و هر تأمین‌کننده را اینجا می‌بینید.</p>
            </div>
            <x-ui.button :href="route('cart.show')" variant="secondary" size="sm" icon="shopping-cart">
                سبد خرید
            </x-ui.button>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <x-ui.stat label="مجموع سفارش‌ها" :value="$orders->total()" icon="package" tone="brand" />
            <x-ui.stat label="امتیاز فعلی" :value="$pointsBalance" icon="award" tone="accent" />
            <x-ui.stat
                label="تخفیف فاکتور بعدی"
                :value="$tierPercent > 0 ? \App\Shared\PersianFormat::percent($tierPercent) : 'ندارد'"
                icon="badge-percent"
                tone="success"
            />
        </div>

        @if ($orders->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="package"
                    title="هنوز سفارشی ثبت نکرده‌اید"
                    description="با انتخاب کالا از فروشگاه و تکمیل سبد خرید، سفارش‌های شما در این صفحه نمایش داده می‌شوند."
                >
                    <x-ui.button :href="route('catalog.index')" variant="primary">رفتن به فروشگاه</x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            {{-- Desktop table --}}
            <div class="hidden md:block">
                <x-ui.table caption="فهرست سفارش‌های من">
                    <thead>
                    <tr>
                        <th>شمارهٔ سفارش</th>
                        <th>وضعیت</th>
                        <th>وضعیت پرداخت</th>
                        <th class="dk-num">مبلغ (تومان)</th>
                        <th>تاریخ ثبت</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td><span class="numeric-ltr font-semibold text-neutral-900">{{ $order->order_number }}</span></td>
                            <td><x-ui.badge :status="$order->status" /></td>
                            <td><x-ui.badge :status="$order->payment_status" /></td>
                            <td class="dk-num"><x-ui.price :amount="(int) $order->grand_total_amount" :unit="false" size="sm" /></td>
                            <td class="tabular-nums text-xs text-neutral-600">{{ \App\Shared\PersianFormat::date($order->placed_at) }}</td>
                            <td class="text-end">
                                <x-ui.button :href="route($routePrefix.'.show', $order)" variant="ghost" size="sm">جزئیات</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-ui.table>
            </div>

            {{-- Mobile cards --}}
            <div class="space-y-3 md:hidden">
                @foreach ($orders as $order)
                    <a href="{{ route($routePrefix.'.show', $order) }}" class="dk-card block space-y-2.5 p-4 no-underline transition hover:border-brand-300">
                        <div class="flex items-center justify-between gap-2">
                            <span class="numeric-ltr text-sm font-bold text-neutral-900">{{ $order->order_number }}</span>
                            <x-ui.badge :status="$order->status" />
                        </div>
                        <div class="flex items-center justify-between gap-2 text-xs text-neutral-600">
                            <span>پرداخت: {{ \App\Shared\PersianFormat::statusMeta($order->payment_status)['label'] }}</span>
                            <span class="tabular-nums">{{ \App\Shared\PersianFormat::date($order->placed_at) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 border-t border-neutral-200 pt-2.5">
                            <x-ui.price :amount="(int) $order->grand_total_amount" size="sm" />
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-brand-700">
                                <span>جزئیات</span>
                                <x-ui.icon name="chevron-left" :size="15" />
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>

            <div class="dk-card px-4 pb-4">
                <x-ui.pagination :paginator="$orders" item-label="سفارش" />
            </div>
        @endif
    </div>
</x-layouts.panel>
