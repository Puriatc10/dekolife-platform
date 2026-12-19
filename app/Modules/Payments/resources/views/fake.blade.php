@extends('layouts.app')

@section('title', 'درگاه پرداخت آزمایشی')
@section('heading', 'درگاه پرداخت آزمایشی')
@section('lead')
    <p class="lead">
        این صفحه شبیه‌ساز درگاه است و فقط در محیط محلی (غیر production) کار می‌کند.
        با زدن دکمهٔ پرداخت، تراکنش در دفتر درگاه آزمایشی ثبت و از همان مسیر کالبک واقعی اعمال می‌شود.
    </p>
@endsection

@section('content')
    <table>
        <tbody>
        <tr><th>سفارش</th><td>{{ $order->order_number }}</td></tr>
        <tr><th>شناسهٔ پرداخت</th><td dir="ltr">{{ $payment->reference }}</td></tr>
        <tr><th>درگاه</th><td>{{ $payment->gateway_key }}</td></tr>
        <tr><th>مبلغ قابل پرداخت</th><td><strong>{{ number_format((int) $payment->amount) }}</strong> تومان</td></tr>
        <tr><th>وضعیت</th><td>{{ $payment->status }}</td></tr>
        </tbody>
    </table>

    <form method="post" action="{{ route('payments.fake.pay', ['reference' => $payment->reference]) }}" style="margin-top:16px;">
        @csrf
        <button type="submit">پرداخت آزمایشی (موفق)</button>
    </form>

    <p class="muted" style="margin-top:12px;">
        در صورت انصراف می‌توانید بدون پرداخت به
        <a href="{{ route('panel.redirect') }}">پنل خود</a>
        برگردید؛ سفارش پس از پایان مهلت ۲۰ دقیقه‌ای خودکار منقضی می‌شود.
    </p>
@endsection
