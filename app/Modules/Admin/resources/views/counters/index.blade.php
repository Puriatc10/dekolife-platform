<x-layouts.panel title="شمارنده‌ها" panel="admin">
    @php($items = [
        ['key' => 'users', 'label' => 'کاربران', 'icon' => 'users', 'tone' => 'brand'],
        ['key' => 'active_users', 'label' => 'کاربران فعال', 'icon' => 'check-circle', 'tone' => 'success'],
        ['key' => 'orders', 'label' => 'سفارش‌ها', 'icon' => 'list-ordered', 'tone' => 'info'],
        ['key' => 'sub_orders', 'label' => 'زیرسفارش‌ها', 'icon' => 'package', 'tone' => 'brand'],
        ['key' => 'paid_sub_orders', 'label' => 'زیرسفارش‌های پرداخت‌شده', 'icon' => 'clock', 'tone' => 'warning'],
        ['key' => 'shipped_sub_orders', 'label' => 'زیرسفارش‌های ارسال‌شده', 'icon' => 'truck', 'tone' => 'info'],
        ['key' => 'payments', 'label' => 'پرداخت‌ها', 'icon' => 'credit-card', 'tone' => 'brand'],
        ['key' => 'captured_payments', 'label' => 'پرداخت‌های موفق', 'icon' => 'check-circle', 'tone' => 'success'],
        ['key' => 'refunds', 'label' => 'بازپرداخت‌ها', 'icon' => 'rotate-ccw', 'tone' => 'accent'],
        ['key' => 'commissions', 'label' => 'کمیسیون‌ها', 'icon' => 'wallet', 'tone' => 'accent'],
    ])

    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">شمارنده‌ها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">آمار زنده و مستقیم از پایگاه داده.</p>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($items as $item)
                <x-ui.stat
                    :label="$item['label']"
                    :value="(int) ($counters[$item['key']] ?? 0)"
                    :icon="$item['icon']"
                    :tone="$item['tone']"
                />
            @endforeach
        </div>

        <x-ui.card title="جدول کامل شمارنده‌ها" padding="none">
            <x-ui.table class="rounded-none border-0" caption="شمارنده‌های سامانه">
                <thead>
                <tr>
                    <th>شاخص</th>
                    <th class="dk-num">تعداد</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td class="font-medium text-neutral-900">{{ $item['label'] }}</td>
                        <td class="dk-num font-bold">{{ \App\Shared\PersianFormat::number((int) ($counters[$item['key']] ?? 0)) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </x-ui.table>
        </x-ui.card>
    </div>
</x-layouts.panel>
