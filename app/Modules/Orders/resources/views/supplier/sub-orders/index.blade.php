@extends('catalog::layouts.panel')

@section('title', 'زیرسفارش‌های من')

@section('content')
    @php($labels = [
        'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده',
        'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده',
    ])
    @php($filters = ['' => 'همه', 'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'])

    <div class="card">
        <h1>زیرسفارش‌های من</h1>
        <div class="actions" style="flex-wrap:wrap;margin-bottom:12px">
            @foreach ($filters as $key => $label)
                <a class="button {{ $status === $key ? '' : 'ghost' }}"
                   href="{{ route('supplier.sub-orders.index', $key === '' ? [] : ['status' => $key]) }}">{{ $label }}</a>
            @endforeach
        </div>

        <table>
            <thead>
            <tr>
                <th>شمارهٔ زیرسفارش</th>
                <th>سفارش</th>
                <th>خریدار</th>
                <th>وضعیت</th>
                <th>مبلغ (تومان)</th>
                <th>شمارهٔ بارنامه</th>
                <th>تاریخ ثبت</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($subOrders as $subOrder)
                <tr>
                    <td>{{ $subOrder->sub_order_number }}</td>
                    <td>{{ $subOrder->order?->order_number ?? '—' }}</td>
                    <td>{{ $subOrder->order?->buyer?->name ?? '—' }}</td>
                    <td><span class="badge">{{ $labels[$subOrder->status] ?? $subOrder->status }}</span></td>
                    <td>{{ number_format((int) $subOrder->total_amount) }}</td>
                    <td>{{ $subOrder->waybill_number ?: '—' }}</td>
                    <td>{{ $subOrder->created_at?->format('Y-m-d') }}</td>
                    <td><a href="{{ route('supplier.sub-orders.show', $subOrder) }}">جزئیات</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">زیرسفارشی در این وضعیت وجود ندارد.</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="pagination">
            @if (! $subOrders->onFirstPage())
                <a class="button ghost" href="{{ $subOrders->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $subOrders->currentPage() }} از {{ $subOrders->lastPage() }} — {{ $subOrders->total() }} زیرسفارش</span>
            @if ($subOrders->hasMorePages())
                <a class="button ghost" href="{{ $subOrders->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    </div>
@endsection
