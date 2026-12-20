<x-layouts.panel title="درگاه پرداخت آزمایشی">
    <div class="mx-auto max-w-xl space-y-5">
        <div class="space-y-1.5">
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">درگاه پرداخت آزمایشی</h1>
            <p class="m-0 text-sm text-neutral-600">
                این صفحه شبیه‌ساز درگاه است و فقط در محیط محلی (غیر production) کار می‌کند.
                با زدن دکمهٔ پرداخت، تراکنش در دفتر درگاه آزمایشی ثبت و از همان مسیر کالبک واقعی اعمال می‌شود.
            </p>
        </div>

        <x-ui.alert tone="warning" title="محیط آزمایشی">
            هیچ وجه واقعی از حساب شما کسر نمی‌شود.
        </x-ui.alert>

        <x-ui.card padding="none">
            <table class="dk-specs">
                <tbody>
                <tr>
                    <th>سفارش</th>
                    <td><span class="numeric-ltr font-semibold">{{ $order->order_number }}</span></td>
                </tr>
                <tr>
                    <th>شناسهٔ پرداخت</th>
                    <td><span class="numeric-ltr">{{ $payment->reference }}</span></td>
                </tr>
                <tr>
                    <th>درگاه</th>
                    <td>{{ $payment->gateway_key }}</td>
                </tr>
                <tr>
                    <th>مبلغ قابل پرداخت</th>
                    <td><x-ui.price :amount="(int) $payment->amount" size="lg" /></td>
                </tr>
                <tr>
                    <th>وضعیت</th>
                    <td><x-ui.badge :status="$payment->status" /></td>
                </tr>
                </tbody>
            </table>
        </x-ui.card>

        <form method="post" action="{{ route('payments.fake.pay', ['reference' => $payment->reference]) }}">
            @csrf
            <x-ui.button type="submit" variant="primary" size="lg" icon="check-circle" class="w-full">
                پرداخت آزمایشی (موفق)
            </x-ui.button>
        </form>

        <p class="m-0 text-center text-xs text-neutral-600">
            در صورت انصراف می‌توانید بدون پرداخت به
            <a href="{{ route('panel.redirect') }}" class="font-semibold text-brand-700">پنل خود</a>
            برگردید؛ سفارش پس از پایان مهلت ۲۰ دقیقه‌ای خودکار منقضی می‌شود.
        </p>
    </div>
</x-layouts.panel>
