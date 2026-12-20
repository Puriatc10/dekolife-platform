<x-layouts.auth title="تأیید دومرحله‌ای پنل مدیریت" heading="تأیید دومرحله‌ای پنل مدیریت">
    <x-slot:lead>
        @if ($verified)
            احراز هویت دومرحله‌ای برای این حساب فعال است. کد ۶ رقمی برنامهٔ احراز هویت را وارد کنید.
        @else
            کد ۶ رقمی برنامهٔ احراز هویت را وارد کنید. اگر نخستین ورود شماست، این کلید را در برنامه ثبت کنید.
        @endif
    </x-slot:lead>

    @if (! $verified)
        <x-ui.alert tone="info" title="کلید ثبت در برنامهٔ احراز هویت">
            <code class="numeric-ltr block break-all rounded bg-neutral-0 px-2.5 py-1.5 font-mono text-xs text-neutral-900">{{ $secret }}</code>
        </x-ui.alert>
    @endif

    <form method="post" action="{{ route('admin.2fa.verify') }}" class="space-y-4">
        @csrf
        <x-ui.input
            name="code"
            label="کد تأیید"
            type="text"
            inputmode="numeric"
            autocomplete="one-time-code"
            maxlength="6"
            dir="ltr"
            placeholder="------"
            class="text-center font-mono text-lg tracking-[0.35em]"
            required
            autofocus
        />

        <x-ui.button type="submit" variant="primary" size="lg" icon="shield-check" class="w-full">تأیید و ورود</x-ui.button>
    </form>

    @if (! $verified)
        <p class="m-0 break-all text-xs leading-relaxed text-neutral-600">
            نشانی ثبت در برنامه:
            <span class="numeric-ltr font-mono text-[11px]">{{ $provisioningUri }}</span>
        </p>
    @endif

    @auth
        <div class="border-t border-neutral-200 pt-4">
            <form method="post" action="{{ route('logout') }}" class="m-0">
                @csrf
                <x-ui.button type="submit" variant="danger" size="sm" icon="log-out" class="w-full">خروج از حساب</x-ui.button>
            </form>
        </div>
    @endauth
</x-layouts.auth>
