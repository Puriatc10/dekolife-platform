<x-layouts.panel :title="'زیرسفارش '.$subOrder->sub_order_number" panel="admin">
    @php($order = $subOrder->order)
    @php($buyer = $order?->buyer)

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">
                        زیرسفارش <span class="numeric-ltr">{{ $subOrder->sub_order_number }}</span>
                    </h1>
                    <x-ui.badge :status="$subOrder->status" />
                </div>
                <p class="m-0 text-sm text-neutral-600">
                    سفارش: <span class="numeric-ltr font-semibold text-neutral-800">{{ $order?->order_number ?? '—' }}</span>
                    <span class="mx-1">·</span>
                    تأمین‌کننده: <strong class="text-neutral-900">{{ $subOrder->seller_name_snapshot }}</strong>
                    <span class="mx-1">·</span>
                    مبلغ: <x-ui.price :amount="(int) $subOrder->total_amount" size="sm" />
                    @if ($subOrder->waybill_number)
                        <span class="mx-1">·</span>
                        بارنامه: <strong class="numeric-ltr">{{ $subOrder->waybill_number }}</strong>
                    @endif
                </p>
                <p class="m-0 text-xs text-neutral-600">
                    خریدار: <strong class="text-neutral-900">{{ $buyer?->name ?? '—' }}</strong>
                    — موبایل: <strong class="numeric-ltr text-neutral-900">{{ $buyer?->mobile ?? '—' }}</strong>
                </p>
            </div>
            <x-ui.button :href="route('admin.sub-orders.index')" variant="secondary" size="sm" icon="arrow-right">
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
                    <tr>
                        <td class="font-semibold text-neutral-900">{{ $item->product_title_snapshot }}</td>
                        <td class="text-neutral-600">{{ $item->variant_title_snapshot ?: '—' }}</td>
                        <td><span class="numeric-ltr text-xs">{{ $item->sku_snapshot }}</span></td>
                        <td class="dk-num">{{ \App\Shared\PersianFormat::number((int) $item->quantity) }}</td>
                        <td class="dk-num"><x-ui.price :amount="(int) $item->resolved_unit_amount" :unit="false" size="sm" /></td>
                        <td class="dk-num"><x-ui.price :amount="(int) $item->line_total_amount" :unit="false" size="sm" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-neutral-600">قلمی ثبت نشده است.</td></tr>
                @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>

        @if ($subOrder->status === 'paid')
            <x-ui.card title="لغو پرداخت‌شده (مسیر استثنا)" subtitle="با لغو، درخواست بازگشت وجه یک‌بار برای این زیرسفارش ثبت می‌شود و امتیاز و کمیسیون برگشت می‌خورد.">
                <form method="post" action="{{ route('admin.sub-orders.cancel', $subOrder) }}"
                      class="max-w-xl space-y-4"
                      onsubmit="return confirm('لغو این زیرسفارش پرداخت‌شده و ثبت بازگشت وجه قطعی است. ادامه می‌دهید؟');">
                    @csrf
                    <x-ui.input name="reason" label="دلیل لغو" textarea maxlength="400" required />
                    <x-ui.button type="submit" variant="danger" icon="x-circle">لغو و ثبت بازگشت وجه</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.panel>
