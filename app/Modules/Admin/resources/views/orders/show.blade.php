@extends('catalog::layouts.panel')

@section('title', 'جزئیات سفارش')

@section('content')
    @php($labels = [
        'awaiting_payment' => 'در انتظار پرداخت', 'paid' => 'پرداخت‌شده', 'awaiting_confirmation' => 'در انتظار تأیید',
        'confirmed' => 'تأییدشده', 'preparing' => 'در حال آماده‌سازی', 'ready_to_ship' => 'آمادهٔ ارسال',
        'shipped' => 'ارسال‌شده', 'delivered' => 'تحویل‌شده', 'completed' => 'تکمیل‌شده',
        'cancelled' => 'لغوشده', 'expired' => 'منقضی‌شده',
    ])

    <div class="card">
        <h1>سفارش {{ $order->order_number }}</h1>
        <p class="muted" style="margin-top:-6px">
            خریدار: {{ $order->buyer?->name ?? '—' }} ({{ $order->buyer?->mobile ?? '—' }})
            — وضعیت: <span class="badge">{{ $labels[$order->status] ?? $order->status }}</span>
            — پرداخت: {{ $order->payment_status }}
            — مبلغ کل: <strong>{{ number_format((int) $order->grand_total_amount) }}</strong> تومان
        </p>

        <h2>زیرسفارش‌ها</h2>
        <table>
            <thead>
            <tr><th>#</th><th>شمارهٔ زیرسفارش</th><th>تأمین‌کننده</th><th>وضعیت</th><th>بارنامه</th><th>مبلغ (تومان)</th><th></th></tr>
            </thead>
            <tbody>
            @forelse ($order->subOrders as $subOrder)
                <tr>
                    <td>{{ $subOrder->id }}</td>
                    <td>{{ $subOrder->sub_order_number }}</td>
                    <td>{{ $subOrder->seller_name_snapshot }}</td>
                    <td><span class="badge">{{ $labels[$subOrder->status] ?? $subOrder->status }}</span></td>
                    <td>{{ $subOrder->waybill_number ?: '—' }}</td>
                    <td>{{ number_format((int) $subOrder->total_amount) }}</td>
                    <td><a href="{{ route('admin.sub-orders.show', $subOrder) }}">جزئیات</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">زیرسفارشی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p><a href="{{ route('admin.orders.index') }}">بازگشت به سفارش‌ها</a></p>
@endsection
