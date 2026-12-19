@extends('catalog::layouts.panel')

@section('title', 'پرداخت‌ها')

@section('content')
    <div class="card">
        <h1>پرداخت‌ها</h1>
        <p class="muted" style="margin-top:-6px">فهرست فقط‌خواندنی پرداخت‌ها.</p>

        <table>
            <thead>
            <tr><th>#</th><th>مرجع</th><th>سفارش</th><th>درگاه</th><th>مبلغ (تومان)</th><th>وضعیت</th><th>وضعیت اعمال</th><th>دریافتی</th><th>شروع</th></tr>
            </thead>
            <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td>{{ $payment->id }}</td>
                    <td dir="ltr">{{ $payment->reference }}</td>
                    <td>{{ $payment->order_id }}</td>
                    <td>{{ $payment->gateway_key }}</td>
                    <td>{{ number_format((int) $payment->amount) }}</td>
                    <td>{{ $payment->status }}</td>
                    <td>{{ $payment->application_status }}</td>
                    <td>{{ $payment->captured_amount !== null ? number_format((int) $payment->captured_amount) : '—' }}</td>
                    <td>{{ $payment->initiated_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">پرداختی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="pagination">
            @if (! $payments->onFirstPage())
                <a class="button ghost" href="{{ $payments->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $payments->currentPage() }} از {{ $payments->lastPage() }} — {{ $payments->total() }} پرداخت</span>
            @if ($payments->hasMorePages())
                <a class="button ghost" href="{{ $payments->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    </div>
@endsection
