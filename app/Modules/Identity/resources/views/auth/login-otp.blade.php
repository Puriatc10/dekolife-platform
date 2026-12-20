@extends('layouts.app')

@section('title', 'ورود با کد یک‌بارمصرف')
@section('heading', 'ورود با کد یک‌بارمصرف')
@section('lead')
    <p class="lead">شمارهٔ موبایل خود را وارد کنید تا یک کد شش‌رقمی برایتان پیامک شود.</p>
@endsection

@section('content')
    <form method="post" action="{{ route('login.otp.request') }}">
        @csrf
        <label for="mobile">شمارهٔ موبایل</label>
        <input id="mobile" name="mobile" inputmode="numeric" value="{{ old('mobile') }}" placeholder="۰۹۱۲۳۴۵۶۷۸۹" required autofocus>

        <button type="submit">ارسال کد ورود</button>
    </form>

    <p class="muted">
        <a href="{{ route('login') }}">ورود با گذرواژه</a>
        — <a href="{{ route('password.request') }}">گذرواژه را فراموش کرده‌اید؟</a>
    </p>
@endsection
