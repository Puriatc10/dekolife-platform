<x-layouts.panel title="کمیسیون‌های من" panel="marketer">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">کمیسیون‌های من</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">
                    هر زیرسفارش پرداخت‌شدهٔ منتسب به معرفی شما یک رکورد کمیسیون «در انتظار» دارد. پرداخت کمیسیون در این نسخه انجام نمی‌شود.
                </p>
            </div>
            <x-ui.button :href="route('marketer.referral')" variant="secondary" size="sm" icon="qr-code">
                بازگشت به لینک و QR
            </x-ui.button>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <x-ui.stat label="تعداد رکوردها" :value="$commissions->count()" icon="file-text" tone="brand" />
            <x-ui.stat label="جمع خالص در انتظار" :value="\App\Shared\PersianFormat::money((int) $pendingTotal)" icon="wallet" tone="accent" />
        </div>

        @if ($commissions->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="wallet"
                    title="هنوز کمیسیونی ثبت نشده است"
                    description="با ثبت سفارش توسط فروشگاه‌های معرفی‌شده توسط شما، رکورد کمیسیون اینجا نمایش داده می‌شود."
                >
                    <x-ui.button :href="route('marketer.referral')" variant="primary">مشاهده لینک و QR</x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <x-ui.table caption="فهرست کمیسیون‌های بازاریاب">
                <thead>
                <tr>
                    <th>#</th>
                    <th>سفارش</th>
                    <th>زیرسفارش</th>
                    <th class="dk-num">مبلغ (تومان)</th>
                    <th>نوع</th>
                    <th>وضعیت</th>
                    <th>تاریخ</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($commissions as $commission)
                    <tr>
                        <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->id) }}</td>
                        <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->order_id) }}</td>
                        <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $commission->sub_order_id) }}</td>
                        <td class="dk-num"><x-ui.price :amount="(int) $commission->amount" :unit="false" size="sm" /></td>
                        <td><x-ui.badge :status="$commission->entry_type" :label="$commission->entry_type === 'award' ? 'کمیسیون' : 'برگشت'" /></td>
                        <td><x-ui.badge :status="$commission->status" :label="$commission->status === 'pending' ? 'در انتظار' : 'برگشت‌خورده'" /></td>
                        <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($commission->created_at) }}</td>
                        <td class="text-end">
                            <x-ui.button :href="route('marketer.commissions.show', ['commission' => $commission->id])" variant="ghost" size="sm">جزئیات</x-ui.button>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </div>
</x-layouts.panel>
