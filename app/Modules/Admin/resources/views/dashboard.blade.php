<x-layouts.panel title="داشبورد مدیریت" panel="admin">
    <div class="space-y-5">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">داشبورد مدیریت</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">
                    {{ $user?->email }} — سطح فعال: <strong>{{ $activeRole?->label_fa }}</strong>
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-ui.button :href="route('admin.merchants.index')" variant="primary" size="sm" icon="store">
                    بررسی فروشگاه‌ها
                </x-ui.button>
                <x-ui.button :href="route('admin.counters.index')" variant="secondary" size="sm" icon="bar-chart">
                    همهٔ شمارنده‌ها
                </x-ui.button>
            </div>
        </div>

        {{-- Real database counters --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <x-ui.stat label="کل کاربران" :value="$counters['users'] ?? 0" icon="users" tone="brand" :href="route('admin.users.index')" />
            <x-ui.stat label="درخواست‌های همکار در انتظار تأیید" :value="$counters['pending_merchants'] ?? 0" icon="clock" tone="warning" :href="route('admin.merchants.index', ['status' => 'pending'])" />
            <x-ui.stat label="سفارش‌ها" :value="$counters['orders'] ?? 0" icon="list-ordered" tone="info" :href="route('admin.orders.index')" />
            <x-ui.stat label="زیرسفارش‌های پرداخت‌شده" :value="$counters['paid_sub_orders'] ?? 0" icon="truck" tone="accent" :href="route('admin.sub-orders.index', ['status' => 'paid'])" />
            <x-ui.stat label="پرداخت‌های موفق" :value="$counters['captured_payments'] ?? 0" icon="check-circle" tone="success" :href="route('admin.payments.index')" />
            <x-ui.stat label="درخواست‌های بازپرداخت" :value="$counters['refunds'] ?? 0" icon="rotate-ccw" tone="brand" :href="route('admin.refunds.index')" />
        </div>

        <x-ui.card title="آخرین رویدادهای حساس" subtitle="۲۰ رویداد اخیر ثبت‌شده در دفتر حسابرسی" padding="none">
            <x-ui.table class="rounded-none border-0" caption="آخرین رویدادهای حساس حسابرسی">
                <thead>
                <tr>
                    <th>#</th>
                    <th>رویداد</th>
                    <th>کاربر</th>
                    <th>سطح</th>
                    <th>زمان</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $event->id) }}</td>
                        <td><span class="numeric-ltr font-mono text-xs text-neutral-900">{{ $event->event }}</span></td>
                        <td class="tabular-nums">{{ $event->actor_id ? \App\Shared\PersianFormat::number((int) $event->actor_id) : '—' }}</td>
                        <td>
                            @if ($event->actor_role)
                                <x-ui.badge tone="neutral" :label="\App\Shared\PersianFormat::roleLabel((string) $event->actor_role)" />
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-xs text-neutral-600"><span class="numeric-ltr">{{ $event->created_at }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-8 text-center text-neutral-600">رویدادی ثبت نشده است.</td>
                    </tr>
                @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    </div>
</x-layouts.panel>
