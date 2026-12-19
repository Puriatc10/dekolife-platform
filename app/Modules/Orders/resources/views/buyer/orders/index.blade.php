@extends('layouts.app')

@section('title', 'سفارش‌های من')
@section('heading', 'سفارش‌های من')
@section('width', 'wide')
@section('lead')
    <p class="lead">وضعیت هر سفارش و هر تأمین‌کننده را اینجا می‌بینید.</p>
    <p class="muted" style="margin-bottom:12px;">
        امتیاز شما: <strong>{{ number_format($pointsBalance) }}</strong>
        — تخفیف فاکتور بعدی: <strong>{{ $tierPercent > 0 ? $tierPercent.'٪' : 'ندارد' }}</strong>
        — <a href="{{ route('cart.show') }}">سبد خرید</a>
    </p>
@endsection

@section('content')
    @php($labels = [
        'awaiting_payment' => 'در انتظار پرداخت', 'paid' => 'پرداخت‌شده', 'processing' => 'در حال پردازش',
        'partially_cancelled' => 'تا حدی لغوشده', 'partially_shipped' => 'تا حدی ارسال‌شده',
        'shipped' => 'ارسال‌شده', 'partially_delivered' => 'تا حدی تحویل‌شده',
        'delivered' => 'تحویل‌شده', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده', 'expired' => 'منقضی‌شده',
    ])

    @if ($orders->isEmpty())
        <p class="muted">هنوز سفارشی ثبت نکرده‌اید.</p>
    @else
        <table>
            <thead>
            <tr><th>شمارهٔ سفارش</th><th>وضعیت</th><th>وضعیت پرداخت</th><th>مبلغ (تومان)</th><th>تاریخ ثبت</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($orders as $order)
                <tr>
                    <td>{{ $order->order_number }}</td>
                    <td><span class="tag approved">{{ $labels[$order->status] ?? $order->status }}</span></td>
                    <td>{{ $order->payment_status }}</td>
                    <td>{{ number_format((int) $order->grand_total_amount) }}</td>
                    <td>{{ $order->placed_at?->format('Y-m-d') }}</td>
                    <td><a href="{{ route($routePrefix.'.show', $order) }}">جزئیات</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div style="margin-top:14px;">
            @if (! $orders->onFirstPage())
                <a href="{{ $orders->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $orders->currentPage() }} از {{ $orders->lastPage() }} — {{ $orders->total() }} سفارش</span>
            @if ($orders->hasMorePages())
                <a href="{{ $orders->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    @endif
@endsection
