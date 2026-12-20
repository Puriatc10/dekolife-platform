<x-layouts.panel title="بازپرداخت‌ها" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">بازپرداخت‌ها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">فهرست فقط‌خواندنی درخواست‌های بازگشت وجه.</p>
        </div>

        <x-ui.table caption="فهرست بازپرداخت‌ها">
            <thead>
            <tr>
                <th>#</th>
                <th>پرداخت</th>
                <th>سفارش</th>
                <th class="dk-num">مبلغ (تومان)</th>
                <th>دلیل</th>
                <th>وضعیت</th>
                <th>مرجع</th>
                <th>درخواست</th>
                <th>پردازش</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($refunds as $refund)
                <tr>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $refund->id) }}</td>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $refund->payment_id) }}</td>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $refund->order_id) }}</td>
                    <td class="dk-num"><x-ui.price :amount="(int) $refund->amount" :unit="false" size="sm" /></td>
                    <td><span class="numeric-ltr font-mono text-xs">{{ $refund->reason_code }}</span></td>
                    <td><x-ui.badge :status="$refund->status" /></td>
                    <td><span class="numeric-ltr font-mono text-xs">{{ $refund->reference }}</span></td>
                    <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($refund->requested_at, true) }}</td>
                    <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($refund->processed_at, true) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-8 text-center text-neutral-600">بازپرداختی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>

        <div class="dk-card px-4 pb-4">
            <x-ui.pagination :paginator="$refunds" item-label="بازپرداخت" />
        </div>
    </div>
</x-layouts.panel>
