<x-layouts.auth title="تغییر گذرواژه" heading="تغییر گذرواژهٔ نخستین ورود">
    <x-slot:lead>
        برای ادامه، گذرواژهٔ موقت خود را با یک گذرواژهٔ تازه جایگزین کنید.
    </x-slot:lead>

    <form method="post" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <x-ui.input
            name="current_password"
            label="گذرواژهٔ فعلی"
            type="password"
            autocomplete="current-password"
            password-toggle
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

    @auth
        <div class="border-t border-neutral-200 pt-4">
            <form method="post" action="{{ route('logout') }}" class="m-0">
                @csrf
                <x-ui.button type="submit" variant="danger" size="sm" icon="log-out" class="w-full">خروج از حساب</x-ui.button>
            </form>
        </div>
    @endauth
</x-layouts.auth>
