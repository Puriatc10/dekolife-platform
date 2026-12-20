<x-layouts.auth title="گذرواژهٔ جدید" heading="گذرواژهٔ جدید">
    <x-slot:lead>
        کد ارسال‌شده به <strong class="numeric-ltr text-neutral-900">{{ $mobile }}</strong> و گذرواژهٔ جدید خود را وارد کنید.
    </x-slot:lead>

    <form method="post" action="{{ route('password.reset.store') }}" class="space-y-4">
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

        <x-ui.input
            name="password"
            label="گذرواژهٔ جدید"
            type="password"
            autocomplete="new-password"
            password-toggle
            required
        />

        <x-ui.input
            name="password_confirmation"
            label="تکرار گذرواژهٔ جدید"
            type="password"
            autocomplete="new-password"
            password-toggle
            required
        />

        <x-ui.button type="submit" variant="primary" size="lg" class="w-full">ثبت گذرواژهٔ جدید</x-ui.button>
    </form>
</x-layouts.auth>
