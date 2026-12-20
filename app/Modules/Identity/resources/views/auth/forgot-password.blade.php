<x-layouts.auth title="بازیابی گذرواژه" heading="بازیابی گذرواژه با پیامک">
    <x-slot:lead>
        شمارهٔ موبایل حساب خود را وارد کنید تا کد بازیابی برایتان پیامک شود.
    </x-slot:lead>

    <form method="post" action="{{ route('password.request.store') }}" class="space-y-4">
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

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">ارسال کد بازیابی</x-ui.button>
    </form>

    <p class="m-0 border-t border-neutral-200 pt-4 text-xs leading-relaxed text-neutral-600">
        برای حساب‌های داخلی (ادمین، فروشگاه، تأمین‌کننده) گذرواژه را مدیر سامانه بازنشانی می‌کند.
    </p>
    <p class="m-0 text-center text-xs">
        <a href="{{ route('login') }}" class="font-semibold text-brand-700 no-underline hover:underline">بازگشت به صفحهٔ ورود</a>
    </p>
</x-layouts.auth>
