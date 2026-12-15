@extends('layouts.app')

@section('title', 'جزئیات کمیسیون')
@section('heading', 'جزئیات کمیسیون')
@section('lead')
    <p class="lead">
        <a href="{{ route('marketer.commissions.index') }}">بازگشت به فهرست کمیسیون‌ها</a>
    </p>
@endsection

@section('content')
    <table>
        <tbody>
        <tr><th>شناسه</th><td>{{ $commission->id }}</td></tr>
        <tr><th>سفارش</th><td>{{ $commission->order_id }}</td></tr>
        <tr><th>زیرسفارش</th><td>{{ $commission->sub_order_id }}</td></tr>
        <tr><th>مبلغ (تومان)</th><td>{{ number_format($commission->amount) }}</td></tr>
        <tr><th>نرخ (پایه)</th><td>{{ $commission->rate_basis_points }}</td></tr>
        <tr><th>نوع</th><td>{{ $commission->entry_type }}</td></tr>
        <tr><th>وضعیت</th><td>{{ $commission->status }}</td></tr>
        <tr><th>کلید یکتا</th><td style="font-family:monospace;">{{ $commission->reference }}</td></tr>
        <tr><th>تاریخ</th><td>{{ $commission->created_at?->format('Y-m-d H:i') }}</td></tr>
        </tbody>
    </table>
@endsection
