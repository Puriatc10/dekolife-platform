<x-layouts.auth title="تأیید کد ورود" heading="تأیید کد ورود">
    <x-slot:lead>
        کد شش‌رقمی ارسال‌شده به <strong class="numeric-ltr text-neutral-900">{{ $mobile }}</strong> را وارد کنید.
    </x-slot:lead>

    <form method="post" action="{{ route('login.otp.verify.store') }}" class="space-y-4">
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

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">ورود</x-ui.button>
    </form>

    <div class="border-t border-neutral-200 pt-4 text-center text-xs text-neutral-600">
        <a href="{{ route('login.otp') }}" class="font-semibold text-brand-700 no-underline hover:underline">تغییر شمارهٔ موبایل</a>
    </div>
</x-layouts.auth>
