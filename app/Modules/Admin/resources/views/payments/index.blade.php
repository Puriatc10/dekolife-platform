<x-layouts.panel title="پرداخت‌ها" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">پرداخت‌ها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">فهرست فقط‌خواندنی پرداخت‌ها.</p>
        </div>

        <x-ui.table caption="فهرست پرداخت‌ها">
            <thead>
            <tr>
                <th>#</th>
                <th>مرجع</th>
                <th>سفارش</th>
                <th>درگاه</th>
                <th class="dk-num">مبلغ (تومان)</th>
                <th>وضعیت</th>
                <th>وضعیت اعمال</th>
                <th class="dk-num">دریافتی</th>
                <th>شروع</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $payment->id) }}</td>
                    <td><span class="numeric-ltr font-mono text-xs">{{ $payment->reference }}</span></td>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $payment->order_id) }}</td>
                    <td>{{ $payment->gateway_key }}</td>
                    <td class="dk-num"><x-ui.price :amount="(int) $payment->amount" :unit="false" size="sm" /></td>
                    <td><x-ui.badge :status="$payment->status" /></td>
                    <td><x-ui.badge :status="$payment->application_status" /></td>
                    <td class="dk-num">
                        @if ($payment->captured_amount !== null)
                            <x-ui.price :amount="(int) $payment->captured_amount" :unit="false" size="sm" />
                        @else
                            —
                        @endif
                    </td>
                    <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($payment->initiated_at, true) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-8 text-center text-neutral-600">پرداختی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>

        <div class="dk-card px-4 pb-4">
            <x-ui.pagination :paginator="$payments" item-label="پرداخت" />
        </div>
    </div>
</x-layouts.panel>
