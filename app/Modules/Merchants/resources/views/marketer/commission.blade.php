<x-layouts.panel title="جزئیات کمیسیون" panel="marketer">
    <div class="mx-auto max-w-2xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">جزئیات کمیسیون</h1>
            <x-ui.button :href="route('marketer.commissions.index')" variant="secondary" size="sm" icon="arrow-right">
                بازگشت به فهرست کمیسیون‌ها
            </x-ui.button>
        </div>

        <x-ui.card padding="none">
            <table class="dk-specs">
                <tbody>
                <tr><th>شناسه</th><td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->id) }}</td></tr>
                <tr><th>سفارش</th><td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->order_id) }}</td></tr>
                <tr><th>زیرسفارش</th><td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->sub_order_id) }}</td></tr>
                <tr><th>مبلغ (تومان)</th><td><x-ui.price :amount="(int) $commission->amount" /></td></tr>
                <tr><th>نرخ (پایه)</th><td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->rate_basis_points) }}</td></tr>
                <tr><th>نوع</th><td><x-ui.badge :status="$commission->entry_type" /></td></tr>
                <tr><th>وضعیت</th><td><x-ui.badge :status="$commission->status" /></td></tr>
                <tr><th>کلید یکتا</th><td><span class="numeric-ltr font-mono text-xs">{{ $commission->reference }}</span></td></tr>
                <tr><th>تاریخ</th><td class="tabular-nums">{{ \App\Shared\PersianFormat::date($commission->created_at, true) }}</td></tr>
                </tbody>
            </table>
        </x-ui.card>
    </div>
</x-layouts.panel>
