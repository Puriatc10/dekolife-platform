@extends('catalog::layouts.panel')

@section('title', 'برندها')

@section('content')
    <div class="card">
        <h1>برندها</h1>
        <p class="muted" style="margin-top:-6px">برند یک فیلتر سراسری است؛ برندی که محصول دارد حذف نمی‌شود، غیرفعال می‌شود.</p>

        <form method="post" action="{{ route('admin.catalog.brands.store') }}">
            @csrf
            <div class="row">
                <div>
                    <label for="name_fa">نام فارسی</label>
                    <input id="name_fa" name="name_fa" required maxlength="160">
                </div>
                <div>
                    <label for="name_en">نام لاتین</label>
                    <input id="name_en" name="name_en" maxlength="160" dir="ltr">
                </div>
                <div>
                    <label for="slug">slug (اختیاری)</label>
                    <input id="slug" name="slug" maxlength="120" dir="ltr">
                </div>
            </div>
            <button class="button" type="submit" style="margin-top:12px">افزودن برند</button>
        </form>
    </div>

    <div class="card">
        <table>
            <thead>
            <tr><th>نام</th><th>slug</th><th>محصولات</th><th>وضعیت</th><th></th></tr>
            </thead>
            <tbody>
            @forelse ($brands as $brand)
                <tr>
                    <td>
                        <form method="post" action="{{ route('admin.catalog.brands.update', $brand) }}" class="actions" style="gap:6px">
                            @csrf
                            @method('PATCH')
                            <input name="name_fa" value="{{ $brand->name_fa }}" required maxlength="160" style="min-width:140px">
                            <input name="name_en" value="{{ $brand->name_en }}" maxlength="160" dir="ltr" style="min-width:120px">
                            <label style="display:flex;gap:4px;align-items:center;margin:0;font-size:.78rem">
                                <input type="checkbox" name="is_active" value="1" style="width:auto" @checked($brand->is_active)> فعال
                            </label>
                            <button class="button" type="submit">ذخیره</button>
                        </form>
                    </td>
                    <td dir="ltr" class="muted">{{ $brand->slug }}</td>
                    <td>{{ $brand->products_count }}</td>
                    <td><span class="badge {{ $brand->is_active ? '' : 'draft' }}">{{ $brand->is_active ? 'فعال' : 'غیرفعال' }}</span></td>
                    <td>
                        <form method="post" action="{{ route('admin.catalog.brands.destroy', $brand) }}">
                            @csrf
                            @method('DELETE')
                            <button class="button danger" type="submit">حذف</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">برندی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
