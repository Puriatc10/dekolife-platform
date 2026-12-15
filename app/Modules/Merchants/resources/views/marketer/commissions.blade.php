@extends('layouts.app')

@section('title', 'کمیسیون‌های من')
@section('heading', 'کمیسیون‌های من')
@section('width', 'wide')
@section('lead')
    <p class="lead">
        هر زیرسفارش پرداخت‌شدهٔ منتسب به معرفی شما یک رکورد کمیسیون «در انتظار» دارد.
        پرداخت کمیسیون در این نسخه انجام نمی‌شود.
    </p>
@endsection

@section('content')
    <p class="muted" style="margin-bottom:10px;">
        جمع خالص: <strong>{{ number_format($pendingTotal) }}</strong> تومان
        — <a href="{{ route('marketer.referral') }}">بازگشت به لینک و QR</a>
    </p>

    @if ($commissions->isEmpty())
        <p class="muted">هنوز کمیسیونی ثبت نشده است.</p>
    @else
        <table>
            <thead>
            <tr><th>#</th><th>سفارش</th><th>زیرسفارش</th><th>مبلغ (تومان)</th><th>نوع</th><th>وضعیت</th><th>تاریخ</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($commissions as $commission)
                <tr>
                    <td>{{ $commission->id }}</td>
                    <td>{{ $commission->order_id }}</td>
                    <td>{{ $commission->sub_order_id }}</td>
                    <td>{{ number_format($commission->amount) }}</td>
                    <td>{{ $commission->entry_type === 'award' ? 'کمیسیون' : 'برگشت' }}</td>
                    <td>
                        <span class="tag {{ $commission->status }}">
                            {{ $commission->status === 'pending' ? 'در انتظار' : 'برگشت‌خورده' }}
                        </span>
                    </td>
                    <td>{{ $commission->created_at?->format('Y-m-d') }}</td>
                    <td><a href="{{ route('marketer.commissions.show', ['commission' => $commission->id]) }}">جزئیات</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
