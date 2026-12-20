<x-layouts.panel title="لینک و QR معرفی" panel="marketer">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">لینک و QR معرفی من</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">
                    این لینک را برای فروشگاه‌ها بفرستید یا QR آن را چاپ کنید. هر فروشگاهی که از این مسیر ثبت‌نام
                    کند به نام شما ثبت می‌شود و تا زمان تأیید ادمین در فهرست پایین دیده می‌شود.
                </p>
            </div>
            <x-ui.button :href="route('marketer.commissions.index')" variant="primary" size="sm" icon="wallet">
                کمیسیون‌های من
            </x-ui.button>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <x-ui.stat label="کل فروشگاه‌های معرفی‌شده" :value="$profiles->count()" icon="store" tone="brand" />
            <x-ui.stat label="تأییدشده توسط مدیر" :value="$approvedCount" icon="check-circle" tone="success" />
        </div>

        <x-ui.card>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-12 md:items-center">
                <div class="space-y-4 md:col-span-8">
                    <div class="dk-field">
                        <label for="ref-link" class="dk-label">لینک معرفی</label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <input id="ref-link" type="text" readonly value="{{ $link }}" dir="ltr" class="dk-input numeric-ltr flex-1 bg-neutral-50 font-mono text-sm">
                            <x-ui.button type="button" variant="secondary" icon="copy" data-copy-target="ref-link">
                                <span data-copy-label>کپی لینک</span>
                            </x-ui.button>
                        </div>
                    </div>

                    <div class="inline-flex items-center gap-2 rounded-lg bg-brand-50 px-3.5 py-2 text-sm text-brand-900">
                        <span>کد معرف:</span>
                        <strong class="numeric-ltr font-mono tracking-wider">{{ $code }}</strong>
                    </div>
                </div>

                <div class="flex flex-col items-center gap-2 md:col-span-4">
                    <span class="text-xs font-semibold text-neutral-700">QR همین لینک</span>
                    <div class="inline-block rounded-xl border border-neutral-200 bg-neutral-0 p-3 shadow-[var(--shadow-1)]">
                        {!! $qr !!}
                    </div>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="فروشگاه‌های ثبت‌شده با معرفی شما" padding="none">
            @if ($profiles->isEmpty())
                <x-ui.empty-state
                    icon="store"
                    title="هنوز فروشگاهی از طریق لینک شما ثبت‌نام نکرده است"
                    description="لینک یا QR معرفی خود را برای فروشگاه‌ها ارسال کنید."
                />
            @else
                <x-ui.table class="rounded-none border-0" caption="فهرست فروشگاه‌های معرفی‌شده">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>کسب‌وکار</th>
                        <th>متقاضی</th>
                        <th>وضعیت</th>
                        <th>کد معرف ثبت‌شده</th>
                        <th>تاریخ</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($profiles as $profile)
                        <tr>
                            <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $profile->id) }}</td>
                            <td class="font-semibold text-neutral-900">{{ $profile->business_name }}</td>
                            <td>{{ $profile->user?->name ?? '—' }}</td>
                            <td><x-ui.badge :status="$profile->status" /></td>
                            <td><span class="numeric-ltr font-mono text-xs">{{ $profile->attribution_code ?? '—' }}</span></td>
                            <td class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::date($profile->attributed_at ?? $profile->created_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-ui.table>
            @endif
        </x-ui.card>
    </div>
</x-layouts.panel>
