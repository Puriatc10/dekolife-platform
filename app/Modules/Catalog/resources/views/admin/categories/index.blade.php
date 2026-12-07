@extends('catalog::layouts.panel')

@section('title', 'دسته‌بندی‌ها')

@section('content')
    <div class="card">
        <h1>دسته‌بندی‌ها</h1>
        <p class="muted" style="margin-top:-6px">درخت حداکثر سه سطح دارد؛ حذف دسته‌ای که محصول یا زیرمجموعه دارد رد می‌شود.</p>

        <form method="post" action="{{ route('admin.catalog.categories.store') }}">
            @csrf
            <div class="row">
                <div>
                    <label for="name_fa">نام</label>
                    <input id="name_fa" name="name_fa" required maxlength="160">
                </div>
                <div>
                    <label for="slug">نشانی (slug، لاتین)</label>
                    <input id="slug" name="slug" maxlength="120" dir="ltr" placeholder="wall-finish">
                </div>
                <div>
                    <label for="parent_id">والد</label>
                    <select id="parent_id" name="parent_id">
                        <option value="">— بدون والد (ریشه) —</option>
                        @foreach ($options as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="sort_order">ترتیب</label>
                    <input id="sort_order" type="number" min="0" name="sort_order" value="0">
                </div>
            </div>
            <label style="display:flex;gap:6px;align-items:center;margin-top:12px">
                <input type="checkbox" name="is_active" value="1" checked style="width:auto"> فعال
            </label>
            <button class="button" type="submit" style="margin-top:12px">افزودن دسته‌بندی</button>
        </form>
    </div>

    <div class="card">
        <table>
            <thead>
            <tr>
                <th>نام</th>
                <th>slug</th>
                <th>محصولات</th>
                <th>ویژگی‌ها</th>
                <th>وضعیت</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($categories as $category)
                <tr>
                    <td style="padding-inline-start:{{ 6 + $category->depth * 22 }}px">{{ $category->name_fa }}</td>
                    <td dir="ltr" class="muted">{{ $category->slug }}</td>
                    <td>{{ $category->products_count }}</td>
                    <td>{{ $category->attributes->count() }}</td>
                    <td>
                        <span class="badge {{ $category->is_active ? '' : 'draft' }}">{{ $category->is_active ? 'فعال' : 'غیرفعال' }}</span>
                    </td>
                    <td>
                        <div class="actions">
                            <a class="button ghost" href="{{ route('admin.catalog.categories.edit', $category) }}">ویرایش</a>
                            <form class="inline-form" method="post" action="{{ route('admin.catalog.categories.destroy', $category) }}">
                                @csrf
                                @method('DELETE')
                                <button class="button danger" type="submit">حذف</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">دسته‌بندی‌ای ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
