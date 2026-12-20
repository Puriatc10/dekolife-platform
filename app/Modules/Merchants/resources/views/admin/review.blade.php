<x-layouts.panel title="بررسی پروفایل‌های فروشگاه و تأمین‌کننده" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">بررسی پروفایل فروشگاه و تأمین‌کننده</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">
                تأیید پروفایل، نقش فروشگاه یا تأمین‌کننده را به کاربر می‌دهد؛ رد آن، دلیل را برای متقاضی ثبت می‌کند. هر دو تصمیم در لاگ حسابرسی ثبت می‌شوند.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach (['pending' => ['در انتظار', 'clock', 'warning'], 'approved' => ['تأییدشده', 'check-circle', 'success'], 'rejected' => ['ردشده', 'x-circle', 'brand']] as $key => [$label, $icon, $tone])
                <a
                    href="{{ route('admin.merchants.index', ['status' => $key]) }}"
                    class="dk-card flex items-center justify-between gap-3 p-4 no-underline transition {{ $status === $key ? 'border-brand-600 bg-brand-50' : 'hover:border-brand-300' }}"
                    @if ($status === $key) aria-current="true" @endif
                >
                    <div class="flex items-center gap-2.5">
                        <x-ui.icon :name="$icon" :size="18" class="{{ $status === $key ? 'text-brand-700' : 'text-neutral-600' }}" />
                        <span class="text-sm font-bold text-neutral-900">{{ $label }}</span>
                    </div>
                    <strong class="text-lg font-extrabold text-neutral-900 tabular-nums" data-value="{{ (int) ($counts[$key] ?? 0) }}">{{ \App\Shared\PersianFormat::number((int) ($counts[$key] ?? 0)) }}</strong>
                </a>
            @endforeach
        </div>

        @if ($profiles->isEmpty())
            <x-ui.card>
                <x-ui.empty-state icon="store" title="در این وضعیت درخواستی وجود ندارد" />
            </x-ui.card>
        @else
            <x-ui.table caption="فهرست درخواست‌های فروشگاه و تأمین‌کننده">
                <thead>
                <tr>
                    <th>#</th>
                    <th>نوع</th>
                    <th>کسب‌وکار</th>
                    <th>متقاضی</th>
                    <th>موبایل</th>
                    <th>استان/شهر</th>
                    <th>بازاریاب</th>
                    <th>وضعیت</th>
                    <th>تصمیم</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($profiles as $profile)
                    <tr>
                        <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $profile->id) }}</td>
                        <td>{{ $profile->type === 'supplier' ? 'تأمین‌کننده' : 'فروشگاه' }}</td>
                        <td>
                            <div class="font-semibold text-neutral-900">{{ $profile->business_name }}</div>
                            @if ($profile->owner_name)
                                <div class="text-xs text-neutral-600">{{ $profile->owner_name }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="font-medium text-neutral-900">{{ $profile->user?->name }}</div>
                            @if ($profile->user?->email)
                                <div class="numeric-ltr text-xs text-neutral-600">{{ $profile->user->email }}</div>
                            @endif
                        </td>
                        <td><span class="numeric-ltr text-xs">{{ $profile->user?->mobile ?? '—' }}</span></td>
                        <td>{{ trim(($profile->province ?? '').' / '.($profile->city ?? ''), ' /') ?: '—' }}</td>
                        <td>
                            @if ($profile->marketer)
                                <div>{{ $profile->marketer->name }}</div>
                                <div class="numeric-ltr font-mono text-xs text-neutral-600">{{ $profile->attribution_code }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td><x-ui.badge :status="$profile->status" /></td>
                        <td class="min-w-[220px]">
                            @if ($profile->isPending())
                                <div class="space-y-2">
                                    <form method="post" action="{{ route('admin.merchants.approve', $profile) }}" class="m-0">
                                        @csrf
                                        <x-ui.button type="submit" variant="primary" size="sm" icon="check-circle" class="w-full">تأیید</x-ui.button>
                                    </form>
                                    <form method="post" action="{{ route('admin.merchants.reject', $profile) }}" class="m-0 flex gap-1.5">
                                        @csrf
                                        <input name="reason" aria-label="دلیل رد" placeholder="دلیل رد" required class="dk-input min-h-9 flex-1 px-2.5 py-1 text-xs">
                                        <x-ui.button type="submit" variant="danger" size="sm">رد</x-ui.button>
                                    </form>
                                </div>
                            @else
                                <span class="text-xs text-neutral-600">{{ $profile->review_note ?: '—' }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </div>
</x-layouts.panel>
