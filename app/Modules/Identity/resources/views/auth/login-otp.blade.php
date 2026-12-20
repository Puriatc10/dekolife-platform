<x-layouts.auth title="ورود با کد یک‌بارمصرف" heading="ورود با کد یک‌بارمصرف">
    <x-slot:lead>
        شمارهٔ موبایل خود را وارد کنید تا یک کد شش‌رقمی برایتان پیامک شود.
    </x-slot:lead>

    <form method="post" action="{{ route('login.otp.request') }}" class="space-y-4">
        @csrf
        <x-ui.input
            name="mobile"
            label="شمارهٔ موبایل"
            inputmode="numeric"
            dir="ltr"
            placeholder="09123456789"
            autocomplete="tel"
            required
            autofocus
        />

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">ارسال کد ورود</x-ui.button>
    </form>

    <div class="space-y-2 border-t border-neutral-200 pt-4 text-center text-xs text-neutral-600">
        <p class="m-0 flex flex-wrap items-center justify-center gap-2">
            <a href="{{ route('login') }}" class="font-semibold text-brand-700 no-underline hover:underline">ورود با گذرواژه</a>
            <span class="text-neutral-400">·</span>
            <a href="{{ route('password.request') }}" class="text-neutral-700 no-underline hover:text-brand-700 hover:underline">گذرواژه را فراموش کرده‌اید؟</a>
        </p>
    </div>
</x-layouts.auth>
