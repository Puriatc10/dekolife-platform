<x-layouts.auth title="ورود" :heading="'ورود به '.config('app.brand.fa')">
    <x-slot:lead>
        برای مشاهدهٔ قیمت سطح کاربری، ثبت سفارش یا مدیریت پنل وارد حساب خود شوید.
    </x-slot:lead>

    <form method="post" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <x-ui.input
            name="email"
            label="ایمیل یا شمارهٔ موبایل"
            type="text"
            dir="ltr"
            autocomplete="username"
            required
            autofocus
        />

        <x-ui.input
            name="password"
            label="گذرواژه"
            type="password"
            autocomplete="current-password"
            password-toggle
            required
        />

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full" icon="log-in">ورود</x-ui.button>
    </form>

    <div class="space-y-2 border-t border-neutral-200 pt-4 text-center text-xs text-neutral-600">
        <p class="m-0 flex flex-wrap items-center justify-center gap-2">
            <a href="{{ route('login.otp') }}" class="font-semibold text-brand-700 no-underline hover:underline">ورود با کد یک‌بارمصرف موبایل</a>
            <span class="text-neutral-400">·</span>
            <a href="{{ route('password.request') }}" class="text-neutral-700 no-underline hover:text-brand-700 hover:underline">گذرواژه را فراموش کرده‌اید؟</a>
        </p>
        <p class="m-0">
            حساب ندارید؟
            <a href="{{ route('register') }}" class="font-semibold text-brand-700 no-underline hover:underline">ثبت‌نام با شمارهٔ موبایل</a>
        </p>
    </div>
</x-layouts.auth>
