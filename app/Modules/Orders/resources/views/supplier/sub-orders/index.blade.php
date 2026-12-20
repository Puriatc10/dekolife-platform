<x-layouts.panel title="زیرسفارش‌های من" panel="supplier">
    @php($filters = ['' => 'همه', 'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'])

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">زیرسفارش‌های من</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600 tabular-nums">
                    مجموع {{ \App\Shared\PersianFormat::number($subOrders->total()) }} زیرسفارش در این نمایش
                </p>
            </div>
            <x-ui.button :href="route('supplier.products.index')" variant="secondary" size="sm" icon="package">
                محصولات من
            </x-ui.button>
        </div>

        <div class="flex flex-wrap gap-2" role="navigation" aria-label="فیلتر وضعیت زیرسفارش">
            @foreach ($filters as $key => $label)
                <a
                    href="{{ route('supplier.sub-orders.index', $key === '' ? [] : ['status' => $key]) }}"
                    class="rounded-lg border px-3.5 py-2 text-xs font-semibold no-underline transition {{ $status === $key ? 'border-brand-600 bg-brand-600 text-white' : 'border-neutral-200 bg-neutral-0 text-neutral-700 hover:border-brand-300 hover:text-brand-700' }}"
                    @if ($status === $key) aria-current="true" @endif
                >
                    {{ $label }}
                </a>
            @endforeach
        </div>

        @if ($subOrders->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="truck"
                    title="زیرسفارشی در این وضعیت وجود ندارد"
                    description="با ثبت و پرداخت سفارش‌های جدید، زیرسفارش‌های مربوط به شما در این بخش ظاهر می‌شوند."
                >
                    @if ($status !== '')
                        <x-ui.button :href="route('supplier.sub-orders.index')" variant="secondary" size="sm">نمایش همه</x-ui.button>
                    @endif
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <div class="hidden md:block">
                <x-ui.table caption="فهرست زیرسفارش‌های تأمین‌کننده">
                    <thead>
                    <tr>
                        <th>شمارهٔ زیرسفارش</th>
                        <th>سفارش</th>
                        <th>خریدار</th>
                        <th>وضعیت</th>
                        <th class="dk-num">مبلغ (تومان)</th>
                        <th>شمارهٔ بارنامه</th>
                        <th>تاریخ ثبت</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($subOrders as $subOrder)
                        <tr>
                            <td><span class="numeric-ltr font-semibold text-neutral-900">{{ $subOrder->sub_order_number }}</span></td>
                            <td><span class="numeric-ltr text-xs text-neutral-700">{{ $subOrder->order?->order_number ?? '—' }}</span></td>
                            <td>{{ $subOrder->order?->buyer?->name ?? '—' }}</td>
                            <td><x-ui.badge :status="$subOrder->status" /></td>
                            <td class="dk-num"><x-ui.price :amount="(int) $subOrder->total_amount" :unit="false" size="sm" /></td>
                            <td><span class="numeric-ltr text-xs">{{ $subOrder->waybill_number ?: '—' }}</span></td>
                            <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($subOrder->created_at) }}</td>
                            <td class="text-end">
                                <x-ui.button :href="route('supplier.sub-orders.show', $subOrder)" variant="ghost" size="sm">جزئیات</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-ui.table>
            </div>

            <div class="space-y-3 md:hidden">
                @foreach ($subOrders as $subOrder)
                    <a href="{{ route('supplier.sub-orders.show', $subOrder) }}" class="dk-card block space-y-2.5 p-4 no-underline transition hover:border-brand-300">
                        <div class="flex items-center justify-between gap-2">
                            <span class="numeric-ltr text-sm font-bold text-neutral-900">{{ $subOrder->sub_order_number }}</span>
                            <x-ui.badge :status="$subOrder->status" />
                        </div>
                        <div class="text-xs text-neutral-600">
                            خریدار: <strong class="text-neutral-900">{{ $subOrder->order?->buyer?->name ?? '—' }}</strong>
                            @if ($subOrder->waybill_number)
                                <span class="mx-1">·</span>
                                بارنامه: <span class="numeric-ltr font-semibold">{{ $subOrder->waybill_number }}</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-2 border-t border-neutral-200 pt-2.5">
                            <x-ui.price :amount="(int) $subOrder->total_amount" size="sm" />
                            <span class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($subOrder->created_at) }}</span>
                        </div>
                    </a>
                @endforeach
            </div>

            <div class="dk-card px-4 pb-4">
                <x-ui.pagination :paginator="$subOrders" item-label="زیرسفارش" />
            </div>
        @endif
    </div>
</x-layouts.panel>
