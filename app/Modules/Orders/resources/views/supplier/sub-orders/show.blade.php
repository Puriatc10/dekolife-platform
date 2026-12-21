<x-layouts.panel :title="'زیرسفارش '.$subOrder->sub_order_number" panel="supplier">
    @php
        $order = $subOrder->order;
        $buyer = $order?->buyer;
        $address = $order?->address_snapshot_json;
    @endphp

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">
                        زیرسفارش <span class="numeric-ltr">{{ $subOrder->sub_order_number }}</span>
                    </h1>
                    <x-ui.badge :status="$subOrder->status" />
                </div>
                <p class="m-0 text-sm text-neutral-600">
                    سفارش: <span class="numeric-ltr font-semibold text-neutral-800">{{ $order?->order_number ?? '—' }}</span>
                    <span class="mx-1">·</span>
                    مبلغ: <x-ui.price :amount="(int) $subOrder->total_amount" size="sm" />
                </p>
            </div>
            <x-ui.button :href="route('supplier.sub-orders.index')" variant="secondary" size="sm" icon="arrow-right">
                بازگشت به زیرسفارش‌ها
            </x-ui.button>
        </div>

        <x-ui.card title="اقلام" padding="none">
            <x-ui.table class="rounded-none border-0" caption="اقلام زیرسفارش">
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
                @forelse ($subOrder->items as $item)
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
                @empty
                    <tr>
                        <td colspan="6" class="py-6 text-center text-neutral-600">قلمی برای این زیرسفارش ثبت نشده است.</td>
                    </tr>
                @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>

        <x-ui.card title="اطلاعات تحویل خریدار">
            <dl class="m-0 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs text-neutral-600">نام خریدار</dt>
                    <dd class="m-0 mt-0.5 font-semibold text-neutral-900">{{ $buyer?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-neutral-600">موبایل خریدار</dt>
                    <dd class="m-0 mt-0.5 font-semibold text-neutral-900"><span class="numeric-ltr">{{ $buyer?->mobile ?? '—' }}</span></dd>
                </div>
                @if ($subOrder->waybill_number)
                    <div>
                        <dt class="text-xs text-neutral-600">شمارهٔ بارنامه</dt>
                        <dd class="m-0 mt-0.5 font-bold text-brand-700"><span class="numeric-ltr">{{ $subOrder->waybill_number }}</span></dd>
                    </div>
                @endif
            </dl>

            <div class="mt-4 border-t border-neutral-200 pt-4">
                @if (is_array($address) && $address !== [])
                    <dl class="m-0 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <dt class="text-xs text-neutral-600">گیرنده</dt>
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
            </div>
        </x-ui.card>

        @if ($subOrder->status === 'paid')
            <x-ui.card title="تأیید سفارش" subtitle="پس از تأیید، می‌توانید شمارهٔ بارنامه را ثبت و کالا را ارسال کنید.">
                <form method="post" action="{{ route('supplier.sub-orders.confirm', $subOrder) }}">
                    @csrf
                    <x-ui.button type="submit" variant="primary" icon="check-circle">تأیید</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        @if ($subOrder->status === 'confirmed')
            <x-ui.card title="ارسال سفارش" subtitle="برای تغییر وضعیت به ارسال‌شده، ثبت شمارهٔ بارنامه الزامی است.">
                <form method="post" action="{{ route('supplier.sub-orders.ship', $subOrder) }}" class="max-w-md space-y-4">
                    @csrf
                    <x-ui.input
                        name="waybill_number"
                        label="شمارهٔ بارنامه"
                        dir="ltr"
                        maxlength="64"
                        pattern=".*\S.*"
                        title="شمارهٔ بارنامه را وارد کنید"
                        placeholder="WB-1405-001"
                        required
                    />
                    <x-ui.button type="submit" variant="primary" icon="truck">ارسال</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.panel>
