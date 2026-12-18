@extends('catalog::layouts.panel')

@section('title', 'بازپرداخت‌ها')

@section('content')
    <div class="card">
        <h1>بازپرداخت‌ها</h1>
        <p class="muted" style="margin-top:-6px">فهرست فقط‌خواندنی درخواست‌های بازگشت وجه.</p>

        <table>
            <thead>
            <tr><th>#</th><th>پرداخت</th><th>سفارش</th><th>مبلغ (تومان)</th><th>دلیل</th><th>وضعیت</th><th>مرجع</th><th>درخواست</th><th>پردازش</th></tr>
            </thead>
            <tbody>
            @forelse ($refunds as $refund)
                <tr>
                    <td>{{ $refund->id }}</td>
                    <td>{{ $refund->payment_id }}</td>
                    <td>{{ $refund->order_id }}</td>
                    <td>{{ number_format((int) $refund->amount) }}</td>
                    <td>{{ $refund->reason_code }}</td>
                    <td>{{ $refund->status }}</td>
                    <td dir="ltr">{{ $refund->reference }}</td>
                    <td>{{ $refund->requested_at?->format('Y-m-d H:i') }}</td>
                    <td>{{ $refund->processed_at?->format('Y-m-d H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">بازپرداختی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="pagination">
            @if (! $refunds->onFirstPage())
                <a class="button ghost" href="{{ $refunds->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $refunds->currentPage() }} از {{ $refunds->lastPage() }} — {{ $refunds->total() }} بازپرداخت</span>
            @if ($refunds->hasMorePages())
                <a class="button ghost" href="{{ $refunds->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    </div>
@endsection
