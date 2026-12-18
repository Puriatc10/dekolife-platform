@extends('layouts.app')

@section('title', 'جزئیات سفارش')
@section('heading', 'سفارش ' . $order->order_number)
@section('width', 'wide')
@section('lead')
    <p class="lead">
        وضعیت هر تأمین‌کننده و شمارهٔ بارنامه را اینجا می‌بینید؛ پس از دریافت کالا، تحویل را ثبت کنید.
        مبلغ کل: <strong>{{ number_format((int) $order->grand_total_amount) }}</strong> تومان
        — وضعیت پرداخت: {{ $order->payment_status }}
    </p>
@endsection

@section('content')
    @php($labels = [
        'awaiting_payment' => 'در انتظار پرداخت', 'paid' => 'پرداخت‌شده', 'awaiting_confirmation' => 'در انتظار تأیید',
        'confirmed' => 'تأییدشده', 'preparing' => 'در حال آماده‌سازی', 'ready_to_ship' => 'آمادهٔ ارسال',
        'shipped' => 'ارسال‌شده', 'delivered' => 'تحویل‌شده', 'completed' => 'تکمیل‌شده',
        'cancelled' => 'لغوشده', 'expired' => 'منقضی‌شده',
    ])

    @forelse ($order->subOrders as $subOrder)
        <div style="border:1px solid #f3f4f6;border-radius:10px;padding:12px;margin-bottom:14px;">
            <h2 style="font-size:.95rem;margin:0 0 6px;">
                {{ $subOrder->seller_name_snapshot }}
                <span class="tag approved">{{ $labels[$subOrder->status] ?? $subOrder->status }}</span>
            </h2>
            <p class="muted" style="margin:0 0 8px;">
                زیرسفارش {{ $subOrder->sub_order_number }}
                — مبلغ: {{ number_format((int) $subOrder->total_amount) }} تومان
                @if ($subOrder->waybill_number)
                    — شمارهٔ بارنامه: <strong dir="ltr">{{ $subOrder->waybill_number }}</strong>
                @endif
            </p>

            <table>
                <thead>
                <tr><th>محصول</th><th>تنوع</th><th>SKU</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr>
                </thead>
                <tbody>
                @foreach ($subOrder->items as $item)
                    <tr>
                        <td>{{ $item->product_title_snapshot }}</td>
                        <td>{{ $item->variant_title_snapshot ?: '—' }}</td>
                        <td dir="ltr">{{ $item->sku_snapshot }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ number_format((int) $item->resolved_unit_amount) }}</td>
                        <td>{{ number_format((int) $item->line_total_amount) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if ($subOrder->status === 'shipped')
                <form method="post" action="{{ route('account.orders.sub-orders.deliver', [$order, $subOrder]) }}"
                      style="margin-top:10px;"
                      onsubmit="return confirm('تحویل این زیرسفارش را ثبت می‌کنید؟');">
                    @csrf
                    <button type="submit">ثبت تحویل</button>
                </form>
            @endif
        </div>
    @empty
        <p class="muted">زیرسفارشی برای این سفارش ثبت نشده است.</p>
    @endforelse

    <p class="muted"><a href="{{ route('account.orders.index') }}">بازگشت به سفارش‌ها</a></p>
@endsection
