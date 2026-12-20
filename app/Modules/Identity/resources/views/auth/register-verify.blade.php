<x-layouts.auth title="تأیید شماره موبایل" heading="کد تأیید را وارد کنید">
    <x-slot:lead>
        کد شش‌رقمی ارسال‌شده به <strong class="numeric-ltr text-neutral-900">{{ $mobile }}</strong> را وارد کنید و نام خود را بنویسید.
    </x-slot:lead>

    <form method="post" action="{{ route('register.verify.store') }}" class="space-y-4">
        @csrf
        <x-ui.input
            name="code"
            label="کد تأیید"
            inputmode="numeric"
            maxlength="6"
            dir="ltr"
            placeholder="------"
            class="text-center font-mono text-lg tracking-[0.35em]"
            required
            autofocus
        />

        <x-ui.input name="name" label="نام و نام خانوادگی" autocomplete="name" required />
        <x-ui.input name="email" label="ایمیل (اختیاری)" type="email" dir="ltr" autocomplete="email" />

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">تأیید و ساخت حساب</x-ui.button>
    </form>

    <form method="post" action="{{ route('register.resend') }}" class="pt-1">
        @csrf
        <x-ui.button type="submit" variant="secondary" size="sm" class="w-full">ارسال دوبارهٔ کد</x-ui.button>
    </form>
</x-layouts.auth>
