<x-layouts.panel title="زیرسفارش‌ها" panel="admin">
    @php($filters = ['' => 'همه', 'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'])

    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">زیرسفارش‌ها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600 tabular-nums">مجموع {{ \App\Shared\PersianFormat::number($subOrders->total()) }} زیرسفارش</p>
        </div>

        <div class="flex flex-wrap gap-2" role="navigation" aria-label="فیلتر وضعیت زیرسفارش">
            @foreach ($filters as $key => $label)
                <a
                    href="{{ route('admin.sub-orders.index', $key === '' ? [] : ['status' => $key]) }}"
                    class="rounded-lg border px-3.5 py-2 text-xs font-semibold no-underline transition {{ $status === $key ? 'border-brand-600 bg-brand-600 text-white' : 'border-neutral-200 bg-neutral-0 text-neutral-700 hover:border-brand-300 hover:text-brand-700' }}"
                    @if ($status === $key) aria-current="true" @endif
                >
                    {{ $label }}
                </a>
            @endforeach
        </div>

        <x-ui.table caption="فهرست زیرسفارش‌ها">
            <thead>
            <tr>
                <th>#</th>
                <th>شمارهٔ زیرسفارش</th>
                <th>سفارش</th>
                <th>تأمین‌کننده</th>
                <th>خریدار</th>
                <th>وضعیت</th>
                <th>بارنامه</th>
                <th class="dk-num">مبلغ (تومان)</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($subOrders as $subOrder)
                <tr>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $subOrder->id) }}</td>
                    <td><span class="numeric-ltr font-semibold text-neutral-900">{{ $subOrder->sub_order_number }}</span></td>
                    <td><span class="numeric-ltr text-xs">{{ $subOrder->order?->order_number ?? '—' }}</span></td>
                    <td>{{ $subOrder->seller_name_snapshot }}</td>
                    <td>{{ $subOrder->order?->buyer?->name ?? '—' }}</td>
                    <td><x-ui.badge :status="$subOrder->status" /></td>
                    <td><span class="numeric-ltr text-xs">{{ $subOrder->waybill_number ?: '—' }}</span></td>
                    <td class="dk-num"><x-ui.price :amount="(int) $subOrder->total_amount" :unit="false" size="sm" /></td>
                    <td class="text-end">
                        <x-ui.button :href="route('admin.sub-orders.show', $subOrder)" variant="ghost" size="sm">جزئیات</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-8 text-center text-neutral-600">زیرسفارشی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>

        <div class="dk-card px-4 pb-4">
            <x-ui.pagination :paginator="$subOrders" item-label="زیرسفارش" />
        </div>
    </div>
</x-layouts.panel>
