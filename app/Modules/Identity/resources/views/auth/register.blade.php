<x-layouts.auth title="ثبت‌نام" heading="ثبت‌نام مشتری">
    <x-slot:lead>
        شمارهٔ موبایل خود را وارد کنید؛ یک کد شش‌رقمی برایتان پیامک می‌شود.
    </x-slot:lead>

    <form method="post" action="{{ route('register.request') }}" class="space-y-4">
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

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">دریافت کد تأیید</x-ui.button>
    </form>

    <div class="border-t border-neutral-200 pt-4 text-center text-xs text-neutral-600">
        <p class="m-0 flex flex-wrap items-center justify-center gap-2">
            <span>حساب دارید؟ <a href="{{ route('login') }}" class="font-semibold text-brand-700 no-underline hover:underline">ورود</a></span>
            <span class="text-neutral-400">·</span>
            <a href="{{ route('password.request') }}" class="text-neutral-700 no-underline hover:text-brand-700 hover:underline">بازیابی با پیامک</a>
        </p>
    </div>
</x-layouts.auth>
