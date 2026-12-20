@extends('layouts.app')

@section('title', 'تأیید کد ورود')
@section('heading', 'تأیید کد ورود')
@section('lead')
    <p class="lead">کد شش‌رقمی ارسال‌شده به <strong dir="ltr">{{ $mobile }}</strong> را وارد کنید.</p>
@endsection

@section('content')
    <form method="post" action="{{ route('login.otp.verify.store') }}">
        @csrf
        <label for="code">کد تأیید</label>
        <input id="code" name="code" inputmode="numeric" maxlength="6" required autofocus>

        <button type="submit">ورود</button>
    </form>

    <p class="muted"><a href="{{ route('login.otp') }}">تغییر شمارهٔ موبایل</a></p>
@endsection
