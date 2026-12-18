@extends('catalog::layouts.panel')

@section('title', 'سفارش‌ها')

@section('content')
    @php($labels = [
        'awaiting_payment' => 'در انتظار پرداخت', 'paid' => 'پرداخت‌شده', 'processing' => 'در حال پردازش',
        'partially_cancelled' => 'تا حدی لغوشده', 'partially_shipped' => 'تا حدی ارسال‌شده',
        'shipped' => 'ارسال‌شده', 'partially_delivered' => 'تا حدی تحویل‌شده',
        'delivered' => 'تحویل‌شده', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده', 'expired' => 'منقضی‌شده',
    ])

    <div class="card">
        <h1>سفارش‌ها</h1>
        <table>
            <thead>
            <tr><th>#</th><th>شمارهٔ سفارش</th><th>خریدار</th><th>وضعیت</th><th>پرداخت</th><th>مبلغ (تومان)</th><th>ثبت</th><th></th></tr>
            </thead>
            <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td>{{ $order->id }}</td>
                    <td>{{ $order->order_number }}</td>
                    <td>{{ $order->buyer?->name ?? '—' }}</td>
                    <td><span class="badge">{{ $labels[$order->status] ?? $order->status }}</span></td>
                    <td>{{ $order->payment_status }}</td>
                    <td>{{ number_format((int) $order->grand_total_amount) }}</td>
                    <td>{{ $order->placed_at?->format('Y-m-d H:i') }}</td>
                    <td><a href="{{ route('admin.orders.show', $order) }}">جزئیات</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">سفارشی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="pagination">
            @if (! $orders->onFirstPage())
                <a class="button ghost" href="{{ $orders->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $orders->currentPage() }} از {{ $orders->lastPage() }} — {{ $orders->total() }} سفارش</span>
            @if ($orders->hasMorePages())
                <a class="button ghost" href="{{ $orders->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    </div>
@endsection
