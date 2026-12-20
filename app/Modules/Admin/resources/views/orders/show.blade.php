<x-layouts.panel :title="'سفارش '.$order->order_number" panel="admin">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">
                        سفارش <span class="numeric-ltr">{{ $order->order_number }}</span>
                    </h1>
                    <x-ui.badge :status="$order->status" />
                    <x-ui.badge :status="$order->payment_status" />
                </div>
                <p class="m-0 text-sm text-neutral-600">
                    خریدار: <strong class="text-neutral-900">{{ $order->buyer?->name ?? '—' }}</strong>
                    (<span class="numeric-ltr">{{ $order->buyer?->mobile ?? '—' }}</span>)
                    <span class="mx-1">·</span>
                    مبلغ کل: <x-ui.price :amount="(int) $order->grand_total_amount" size="sm" />
                </p>
            </div>
            <x-ui.button :href="route('admin.orders.index')" variant="secondary" size="sm" icon="arrow-right">
                بازگشت به سفارش‌ها
            </x-ui.button>
        </div>

        <x-ui.card title="زیرسفارش‌ها" padding="none">
            <x-ui.table class="rounded-none border-0" caption="زیرسفارش‌های این سفارش">
                <thead>
                <tr>
                    <th>#</th>
                    <th>شمارهٔ زیرسفارش</th>
                    <th>تأمین‌کننده</th>
                    <th>وضعیت</th>
                    <th>بارنامه</th>
                    <th class="dk-num">مبلغ (تومان)</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($order->subOrders as $subOrder)
                    <tr>
                        <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $subOrder->id) }}</td>
                        <td><span class="numeric-ltr font-semibold text-neutral-900">{{ $subOrder->sub_order_number }}</span></td>
                        <td>{{ $subOrder->seller_name_snapshot }}</td>
                        <td><x-ui.badge :status="$subOrder->status" /></td>
                        <td><span class="numeric-ltr text-xs">{{ $subOrder->waybill_number ?: '—' }}</span></td>
                        <td class="dk-num"><x-ui.price :amount="(int) $subOrder->total_amount" :unit="false" size="sm" /></td>
                        <td class="text-end">
                            <x-ui.button :href="route('admin.sub-orders.show', $subOrder)" variant="ghost" size="sm">جزئیات</x-ui.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-neutral-600">زیرسفارشی ثبت نشده است.</td></tr>
                @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    </div>
</x-layouts.panel>
