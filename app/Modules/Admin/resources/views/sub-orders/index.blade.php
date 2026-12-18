@extends('catalog::layouts.panel')

@section('title', 'زیرسفارش‌ها')

@section('content')
    @php($labels = [
        'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده',
        'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده',
    ])
    @php($filters = ['' => 'همه', 'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'])

    <div class="card">
        <h1>زیرسفارش‌ها</h1>
        <div class="actions" style="flex-wrap:wrap;margin-bottom:12px">
            @foreach ($filters as $key => $label)
                <a class="button {{ $status === $key ? '' : 'ghost' }}"
                   href="{{ route('admin.sub-orders.index', $key === '' ? [] : ['status' => $key]) }}">{{ $label }}</a>
            @endforeach
        </div>

        <table>
            <thead>
            <tr><th>#</th><th>شمارهٔ زیرسفارش</th><th>سفارش</th><th>تأمین‌کننده</th><th>خریدار</th><th>وضعیت</th><th>بارنامه</th><th>مبلغ (تومان)</th><th></th></tr>
            </thead>
            <tbody>
            @forelse ($subOrders as $subOrder)
                <tr>
                    <td>{{ $subOrder->id }}</td>
                    <td>{{ $subOrder->sub_order_number }}</td>
                    <td>{{ $subOrder->order?->order_number ?? '—' }}</td>
                    <td>{{ $subOrder->seller_name_snapshot }}</td>
                    <td>{{ $subOrder->order?->buyer?->name ?? '—' }}</td>
                    <td><span class="badge">{{ $labels[$subOrder->status] ?? $subOrder->status }}</span></td>
                    <td>{{ $subOrder->waybill_number ?: '—' }}</td>
                    <td>{{ number_format((int) $subOrder->total_amount) }}</td>
                    <td><a href="{{ route('admin.sub-orders.show', $subOrder) }}">جزئیات</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">زیرسفارشی ثبت نشده است.</td></tr>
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
