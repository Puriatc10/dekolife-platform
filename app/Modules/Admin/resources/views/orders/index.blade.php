<x-layouts.panel title="سفارش‌ها" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">سفارش‌ها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600 tabular-nums">مجموع {{ \App\Shared\PersianFormat::number($orders->total()) }} سفارش</p>
        </div>

        <x-ui.table caption="فهرست سفارش‌های کل سامانه">
            <thead>
            <tr>
                <th>#</th>
                <th>شمارهٔ سفارش</th>
                <th>خریدار</th>
                <th>وضعیت</th>
                <th>پرداخت</th>
                <th class="dk-num">مبلغ (تومان)</th>
                <th>ثبت</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $order->id) }}</td>
                    <td><span class="numeric-ltr font-semibold text-neutral-900">{{ $order->order_number }}</span></td>
                    <td>{{ $order->buyer?->name ?? '—' }}</td>
                    <td><x-ui.badge :status="$order->status" /></td>
                    <td><x-ui.badge :status="$order->payment_status" /></td>
                    <td class="dk-num"><x-ui.price :amount="(int) $order->grand_total_amount" :unit="false" size="sm" /></td>
                    <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($order->placed_at, true) }}</td>
                    <td class="text-end">
                        <x-ui.button :href="route('admin.orders.show', $order)" variant="ghost" size="sm">جزئیات</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-8 text-center text-neutral-600">سفارشی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>

        <div class="dk-card px-4 pb-4">
            <x-ui.pagination :paginator="$orders" item-label="سفارش" />
        </div>
    </div>
</x-layouts.panel>
