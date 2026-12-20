<x-layouts.panel title="کاربران" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">کاربران</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">فعال‌سازی (تأیید) و غیرفعال‌سازی حساب‌ها؛ هر تصمیم در لاگ حسابرسی ثبت می‌شود.</p>
        </div>

        <x-ui.table caption="فهرست کاربران سامانه">
            <thead>
            <tr>
                <th>#</th>
                <th>نام</th>
                <th>ایمیل</th>
                <th>موبایل</th>
                <th>نقش‌ها</th>
                <th>وضعیت</th>
                <th>عملیات</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($users as $user)
                <tr>
                    <td class="tabular-nums">{{ \App\Shared\PersianFormat::number((int) $user->id) }}</td>
                    <td class="font-semibold text-neutral-900">{{ $user->name }}</td>
                    <td><span class="numeric-ltr text-xs">{{ $user->email ?? '—' }}</span></td>
                    <td><span class="numeric-ltr text-xs">{{ $user->mobile ?? '—' }}</span></td>
                    <td>
                        <div class="flex flex-wrap gap-1">
                            @forelse ($user->roles as $role)
                                <x-ui.badge tone="neutral" :label="\App\Shared\PersianFormat::roleLabel($role->code)" />
                            @empty
                                <span class="text-neutral-600">—</span>
                            @endforelse
                        </div>
                    </td>
                    <td><x-ui.badge :status="$user->is_active ? 'active' : 'inactive'" /></td>
                    <td>
                        @if (! $user->is_active)
                            <form class="m-0 inline-flex" method="post" action="{{ route('admin.users.approve', $user) }}">
                                @csrf
                                <x-ui.button type="submit" variant="primary" size="sm">تأیید/فعال‌سازی</x-ui.button>
                            </form>
                        @elseif ((int) $user->id !== (int) auth()->id())
                            <form class="m-0 inline-flex" method="post" action="{{ route('admin.users.deactivate', $user) }}"
                                  onsubmit="return confirm('حساب این کاربر غیرفعال شود؟');">
                                @csrf
                                <x-ui.button type="submit" variant="danger" size="sm">غیرفعال‌سازی</x-ui.button>
                            </form>
                        @else
                            <span class="text-xs text-neutral-600">حساب شما</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-8 text-center text-neutral-600">کاربری ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>

        <div class="dk-card px-4 pb-4">
            <x-ui.pagination :paginator="$users" item-label="کاربر" />
        </div>
    </div>
</x-layouts.panel>
