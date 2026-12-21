<x-layouts.panel :title="'سفارش '.$order->order_number">
    @php
        $address = $order->address_snapshot_json;
    @endphp

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">
                        سفارش <span class="numeric-ltr">{{ $order->order_number }}</span>
                    </h1>
                    <x-ui.badge :status="$order->status" />
                    <x-ui.badge :status="$order->payment_status" />
                </div>
                <p class="m-0 text-sm text-neutral-600">
                    وضعیت هر تأمین‌کننده و شمارهٔ بارنامه را اینجا می‌بینید؛ پس از دریافت کالا، تحویل را ثبت کنید.
                </p>
            </div>
            <x-ui.button :href="route($routePrefix.'.index')" variant="secondary" size="sm" icon="arrow-right">
                بازگشت به سفارش‌ها
            </x-ui.button>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <x-ui.stat label="مبلغ کل سفارش" :value="\App\Shared\PersianFormat::money((int) $order->grand_total_amount)" icon="credit-card" tone="brand" />
            <x-ui.stat label="امتیاز فعلی شما" :value="$pointsBalance" icon="award" tone="accent" />
            <x-ui.stat
                label="تخفیف فاکتور بعدی"
                :value="$tierPercent > 0 ? \App\Shared\PersianFormat::percent($tierPercent) : 'ندارد'"
                icon="badge-percent"
                tone="success"
            />
        </div>

        @if ($order->isAwaitingPayment() && $order->expires_at->isFuture())
            <x-ui.alert tone="warning" title="در انتظار پرداخت">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <span>
                        مهلت پرداخت تا ساعت
                        <strong class="numeric-ltr">{{ $order->expires_at->copy()->timezone('Asia/Tehran')->format('H:i') }}</strong>
                        (به وقت تهران)
                    </span>
                    <form method="post" action="{{ route('orders.pay', $order) }}" class="m-0">
                        @csrf
                        <x-ui.button type="submit" variant="primary" icon="credit-card">پرداخت سفارش</x-ui.button>
                    </form>
                </div>
            </x-ui.alert>
        @endif

        <x-ui.card title="نشانی تحویل">
            @if (is_array($address) && $address !== [])
                <dl class="m-0 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-xs text-neutral-600">نام گیرنده</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-neutral-900">{{ $address['receiver_name'] ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-neutral-600">موبایل گیرنده</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-neutral-900"><span class="numeric-ltr">{{ $address['receiver_mobile'] ?? '—' }}</span></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-neutral-600">استان / شهر</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-neutral-900">{{ $address['province'] ?? '—' }} / {{ $address['city'] ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-neutral-600">کد پستی</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-neutral-900"><span class="numeric-ltr">{{ $address['postal_code'] ?? '—' }}</span></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-neutral-600">نشانی کامل</dt>
                        <dd class="m-0 mt-0.5 font-medium text-neutral-900">{{ $address['address'] ?? '—' }}</dd>
                    </div>
                </dl>
            @else
                <p class="m-0 text-sm text-neutral-600">نشانی ثبت‌شده‌ای وجود ندارد.</p>
            @endif
        </x-ui.card>

        @forelse ($order->subOrders as $subOrder)
            <x-ui.card padding="none">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3.5 md:px-6">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="m-0 text-base font-bold text-neutral-900">{{ $subOrder->seller_name_snapshot }}</h2>
                            <x-ui.badge :status="$subOrder->status" />
                        </div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-neutral-600">
                            <span>زیرسفارش: <span class="numeric-ltr font-semibold text-neutral-800">{{ $subOrder->sub_order_number }}</span></span>
                            <span>مبلغ: <x-ui.price :amount="(int) $subOrder->total_amount" size="sm" /></span>
                            @if ($subOrder->waybill_number)
                                <span>شمارهٔ بارنامه: <strong class="numeric-ltr text-neutral-900">{{ $subOrder->waybill_number }}</strong></span>
                            @endif
                        </div>
                    </div>

                    @if ($subOrder->status === 'shipped')
                        <form method="post" action="{{ route($routePrefix.'.sub-orders.deliver', [$order, $subOrder]) }}"
                              class="m-0"
                              onsubmit="return confirm('تحویل این زیرسفارش را ثبت می‌کنید؟');">
                            @csrf
                            <x-ui.button type="submit" variant="primary" size="sm" icon="check-circle">ثبت تحویل</x-ui.button>
                        </form>
                    @endif
                </div>

                <x-ui.table class="border-0 rounded-none" caption="اقلام زیرسفارش {{ $subOrder->sub_order_number }}">
                    <thead>
                    <tr>
                        <th>محصول</th>
                        <th>تنوع</th>
                        <th>SKU</th>
                        <th class="dk-num">تعداد</th>
                        <th class="dk-num">قیمت واحد (تومان)</th>
                        <th class="dk-num">جمع (تومان)</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($subOrder->items as $item)
                        @php
                            $itemCover = $item->product?->relationLoaded('media') ? $item->product->primaryImage() : null;
                            [$itemCoverWidth, $itemCoverHeight] = $itemCover ? $itemCover->dimensions(48) : [48, 48];
                        @endphp
                        <tr>
                            <td class="font-semibold text-neutral-900">
                                <div class="flex items-center gap-2.5">
                                    @if ($itemCover)
                                        <img
                                            src="{{ $itemCover->thumbUrl() }}"
                                            alt="{{ $itemCover->alt ?? $item->product_title_snapshot }}"
                                            width="{{ $itemCoverWidth }}"
                                            height="{{ $itemCoverHeight }}"
                                            loading="lazy"
                                            decoding="async"
                                            class="h-10 w-10 shrink-0 rounded-lg border border-neutral-200 object-cover"
                                        >
                                    @else
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-400" aria-hidden="true">
                                            <x-ui.icon name="package" :size="16" />
                                        </span>
                                    @endif
                                    <span>{{ $item->product_title_snapshot }}</span>
                                </div>
                            </td>
                            <td class="text-neutral-600">{{ $item->variant_title_snapshot ?: '—' }}</td>
                            <td><span class="numeric-ltr text-xs">{{ $item->sku_snapshot }}</span></td>
                            <td class="dk-num">{{ \App\Shared\PersianFormat::number((int) $item->quantity) }}</td>
                            <td class="dk-num"><x-ui.price :amount="(int) $item->resolved_unit_amount" :unit="false" size="sm" /></td>
                            <td class="dk-num"><x-ui.price :amount="(int) $item->line_total_amount" :unit="false" size="sm" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-ui.table>
            </x-ui.card>
        @empty
            <x-ui.card>
                <x-ui.empty-state icon="package" title="زیرسفارشی برای این سفارش ثبت نشده است" />
            </x-ui.card>
        @endforelse
    </div>
</x-layouts.panel>
