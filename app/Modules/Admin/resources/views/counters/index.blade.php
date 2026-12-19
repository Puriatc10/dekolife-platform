@extends('catalog::layouts.panel')

@section('title', 'شمارنده‌ها')

@section('content')
    @php($items = [
        'users' => 'کاربران',
        'active_users' => 'کاربران فعال',
        'orders' => 'سفارش‌ها',
        'sub_orders' => 'زیرسفارش‌ها',
        'paid_sub_orders' => 'زیرسفارش‌های پرداخت‌شده',
        'shipped_sub_orders' => 'زیرسفارش‌های ارسال‌شده',
        'payments' => 'پرداخت‌ها',
        'captured_payments' => 'پرداخت‌های موفق',
        'refunds' => 'بازپرداخت‌ها',
        'commissions' => 'کمیسیون‌ها',
    ])

    <div class="card">
        <h1>شمارنده‌ها</h1>
        <table>
            <thead><tr><th>شاخص</th><th>تعداد</th></tr></thead>
            <tbody>
            @foreach ($items as $key => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ number_format((int) ($counters[$key] ?? 0)) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
