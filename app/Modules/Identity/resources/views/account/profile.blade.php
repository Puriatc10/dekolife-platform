<x-layouts.panel title="پروفایل کاربری">
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">ویرایش پروفایل</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">نام و ایمیل را می‌توانید مستقیماً تغییر دهید. تغییر شمارهٔ موبایل نیاز به تأیید پیامکی دارد.</p>
        </div>

        <x-ui.card title="اطلاعات حساب">
            <form method="post" action="{{ route('profile.update') }}" class="space-y-4">
                @csrf
                <x-ui.input name="name" label="نام و نام خانوادگی" :value="$user->name" autocomplete="name" required />
                <x-ui.input name="email" label="ایمیل" type="email" dir="ltr" :value="$user->email" autocomplete="email" />
                <x-ui.input
                    name="national_id"
                    label="کد ملی"
                    inputmode="numeric"
                    maxlength="10"
                    dir="ltr"
                    :value="$nationalId"
                    hint="کد ملی تکراری پذیرفته نمی‌شود؛ همین قاعده برای فروشگاه و تأمین‌کننده هم اعمال می‌شود."
                />
                <x-ui.button type="submit" variant="primary" icon="check-circle">ذخیرهٔ اطلاعات</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card title="شمارهٔ موبایل">
            <div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-neutral-700">
                <span>شمارهٔ فعلی:</span>
                <strong class="numeric-ltr text-neutral-900">{{ $user->mobile ?? 'ثبت نشده' }}</strong>
                @if ($user->mobile_verified_at)
                    <x-ui.badge status="approved" label="تأییدشده" />
                @endif
            </div>

            <form method="post" action="{{ route('profile.mobile.request') }}" class="space-y-4">
                @csrf
                <x-ui.input name="mobile" label="شمارهٔ جدید" inputmode="numeric" dir="ltr" placeholder="09123456789" required />
                <x-ui.button type="submit" variant="secondary">ارسال کد به شمارهٔ جدید</x-ui.button>
            </form>

            @if ($pendingMobile)
                <form method="post" action="{{ route('profile.mobile.confirm') }}" class="mt-5 space-y-4 border-t border-neutral-200 pt-5">
                    @csrf
                    <x-ui.input
                        id="mobile_code"
                        name="code"
                        :label="'کد ارسال‌شده به '.$pendingMobile"
                        inputmode="numeric"
                        maxlength="6"
                        dir="ltr"
                        autocomplete="one-time-code"
                        required
                    />
                    <x-ui.button type="submit" variant="primary">تأیید و جایگزینی شماره</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    </div>
</x-layouts.panel>
