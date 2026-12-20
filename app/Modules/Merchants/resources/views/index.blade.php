<x-layouts.panel title="پروفایل فروشگاه و تأمین‌کننده">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">درخواست‌های فروشگاه و تأمین‌کننده</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">
                پروفایل پس از ثبت، در انتظار تأیید ادمین است. تا زمان تأیید، پنل فروشگاه یا تأمین‌کننده باز نمی‌شود.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <a href="{{ route('merchant.profiles.create', ['type' => 'store']) }}" class="dk-card flex items-start gap-3.5 p-5 no-underline transition hover:border-brand-300 hover:shadow-[var(--shadow-2)]">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <x-ui.icon name="store" :size="22" />
                </span>
                <div>
                    <h2 class="m-0 text-base font-bold text-neutral-900">پروفایل فروشگاه</h2>
                    <p class="m-0 mt-1 text-xs text-neutral-600">برای همکاران فروشندهٔ کالا (پیوست ۳ بند ۱).</p>
                </div>
            </a>

            <a href="{{ route('merchant.profiles.create', ['type' => 'supplier']) }}" class="dk-card flex items-start gap-3.5 p-5 no-underline transition hover:border-brand-300 hover:shadow-[var(--shadow-2)]">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-accent-100 text-accent-800">
                    <x-ui.icon name="package" :size="22" />
                </span>
                <div>
                    <h2 class="m-0 text-base font-bold text-neutral-900">پروفایل تأمین‌کننده</h2>
                    <p class="m-0 mt-1 text-xs text-neutral-600">برای تأمین‌کنندگان کالا و خدمات (پیوست ۳ بند ۴).</p>
                </div>
            </a>
        </div>

        @if ($profiles->isEmpty())
            <x-ui.card>
                <x-ui.empty-state icon="store" title="هنوز درخواستی ثبت نکرده‌اید" description="برای خرید همکار یا عرضهٔ کالا یکی از گزینه‌های بالا را تکمیل کنید." />
            </x-ui.card>
        @else
            <x-ui.table caption="فهرست درخواست‌های فروشگاه و تأمین‌کننده">
                <thead>
                <tr>
                    <th>نوع</th>
                    <th>نام کسب‌وکار</th>
                    <th>وضعیت</th>
                    <th>یادداشت بررسی</th>
                    <th>تاریخ</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($profiles as $profile)
                    <tr>
                        <td>{{ $profile->type === 'supplier' ? 'تأمین‌کننده' : 'فروشگاه' }}</td>
                        <td class="font-semibold text-neutral-900">{{ $profile->business_name }}</td>
                        <td><x-ui.badge :status="$profile->status" /></td>
                        <td class="text-xs text-neutral-600">{{ $profile->review_note ?? '—' }}</td>
                        <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($profile->created_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </div>
</x-layouts.panel>
