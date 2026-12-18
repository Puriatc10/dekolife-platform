@extends('catalog::layouts.panel')

@section('title', 'کاربران')

@section('content')
    <div class="card">
        <h1>کاربران</h1>
        <p class="muted" style="margin-top:-6px">فعال‌سازی (تأیید) و غیرفعال‌سازی حساب‌ها؛ هر تصمیم در لاگ حسابرسی ثبت می‌شود.</p>

        <table>
            <thead>
            <tr><th>#</th><th>نام</th><th>ایمیل</th><th>موبایل</th><th>نقش‌ها</th><th>وضعیت</th><th>عملیات</th></tr>
            </thead>
            <tbody>
            @forelse ($users as $user)
                <tr>
                    <td>{{ $user->id }}</td>
                    <td>{{ $user->name }}</td>
                    <td dir="ltr">{{ $user->email ?? '—' }}</td>
                    <td dir="ltr">{{ $user->mobile ?? '—' }}</td>
                    <td>{{ $user->roles->pluck('code')->implode(', ') ?: '—' }}</td>
                    <td>
                        <span class="badge {{ $user->is_active ? '' : 'archived' }}">{{ $user->is_active ? 'فعال' : 'غیرفعال' }}</span>
                    </td>
                    <td>
                        @if (! $user->is_active)
                            <form class="inline-form" method="post" action="{{ route('admin.users.approve', $user) }}">
                                @csrf
                                <button class="button" type="submit" style="padding:6px 10px;font-size:.78rem;">تأیید/فعال‌سازی</button>
                            </form>
                        @elseif ((int) $user->id !== (int) auth()->id())
                            <form class="inline-form" method="post" action="{{ route('admin.users.deactivate', $user) }}"
                                  onsubmit="return confirm('حساب این کاربر غیرفعال شود؟');">
                                @csrf
                                <button class="button danger" type="submit" style="padding:6px 10px;font-size:.78rem;">غیرفعال‌سازی</button>
                            </form>
                        @else
                            <span class="muted">حساب شما</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">کاربری ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="pagination">
            @if (! $users->onFirstPage())
                <a class="button ghost" href="{{ $users->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $users->currentPage() }} از {{ $users->lastPage() }} — {{ $users->total() }} کاربر</span>
            @if ($users->hasMorePages())
                <a class="button ghost" href="{{ $users->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    </div>
@endsection
