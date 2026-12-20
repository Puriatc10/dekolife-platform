<x-layouts.panel :title="$type === 'supplier' ? 'پروفایل تأمین‌کننده' : 'پروفایل فروشگاه'">
    <div class="mx-auto max-w-2xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">
                    {{ $type === 'supplier' ? 'ثبت پروفایل تأمین‌کننده' : 'ثبت پروفایل فروشگاه' }}
                </h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">
                    اطلاعات کسب‌وکار را وارد کنید. کد ملی برای جلوگیری از ثبت تکراری بررسی می‌شود و پس از ثبت، درخواست برای تأیید به ادمین می‌رود.
                </p>
            </div>
            <x-ui.button :href="route('merchant.profiles.index')" variant="secondary" size="sm" icon="arrow-right">بازگشت</x-ui.button>
        </div>

        @if ($profile)
            <x-ui.alert tone="info">
                برای این نوع پروفایل ثبت کرده‌اید؛ وضعیت فعلی:
                <strong>{{ \App\Shared\PersianFormat::statusMeta($profile->status)['label'] }}</strong>
                — ثبت دوباره، درخواست را به‌روزرسانی و به صف بررسی برمی‌گرداند.
            </x-ui.alert>
        @endif

        <x-ui.card>
            <form method="post" action="{{ route('merchant.profiles.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">

                <x-ui.input name="business_name" label="نام کسب‌وکار" :value="$profile?->business_name" required autofocus />
                <x-ui.input name="owner_name" label="نام مالک / مسئول" :value="$profile?->owner_name" />
                <x-ui.input name="national_id" label="کد ملی مالک" inputmode="numeric" maxlength="10" dir="ltr" required />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input name="province" label="استان" :value="$profile?->province" />
                    <x-ui.input name="city" label="شهر" :value="$profile?->city" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input name="postal_code" label="کد پستی" inputmode="numeric" maxlength="10" dir="ltr" autocomplete="postal-code" :value="$profile?->postal_code" />
                    <x-ui.input name="phone" label="تلفن" inputmode="tel" dir="ltr" autocomplete="tel" :value="$profile?->phone" />
                </div>

                <x-ui.input name="address" label="نشانی" textarea rows="3" :value="$profile?->address" />

                <x-ui.button type="submit" variant="primary" size="lg" icon="check-circle" class="w-full sm:w-auto">ثبت برای بررسی</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</x-layouts.panel>
