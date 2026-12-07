@extends('catalog::layouts.panel')

@section('title', 'ویرایش دسته‌بندی')

@section('content')
    <div class="card">
        <h1>ویرایش «{{ $category->name_fa }}»</h1>

        <form method="post" action="{{ route('admin.catalog.categories.update', $category) }}">
            @csrf
            @method('PATCH')
            <div class="row">
                <div>
                    <label for="name_fa">نام</label>
                    <input id="name_fa" name="name_fa" required maxlength="160" value="{{ old('name_fa', $category->name_fa) }}">
                </div>
                <div>
                    <label for="slug">نشانی (slug)</label>
                    <input id="slug" name="slug" maxlength="120" dir="ltr" value="{{ old('slug', $category->slug) }}">
                    <p class="muted" style="margin:6px 0 0">با تغییر slug، نشانی قبلی به نشانی جدید هدایت می‌شود.</p>
                </div>
                <div>
                    <label for="parent_id">والد</label>
                    <select id="parent_id" name="parent_id">
                        <option value="">— بدون والد —</option>
                        @foreach ($categories as $id => $label)
                            @continue((int) $id === (int) $category->id)
                            <option value="{{ $id }}" @selected((int) old('parent_id', $category->parent_id) === (int) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="sort_order">ترتیب</label>
                    <input id="sort_order" type="number" min="0" name="sort_order" value="{{ old('sort_order', $category->sort_order) }}">
                </div>
            </div>
            <label style="display:flex;gap:6px;align-items:center;margin-top:12px">
                <input type="checkbox" name="is_active" value="1" style="width:auto" @checked($category->is_active)> فعال
            </label>
            <button class="button" type="submit" style="margin-top:12px">ذخیره</button>
            <a class="button ghost" href="{{ route('admin.catalog.categories.index') }}">بازگشت</a>
        </form>
    </div>

    <div class="card">
        <h2>ویژگی‌های فیلترپذیر این دسته</h2>

        @forelse ($attributes as $attribute)
            <form method="post" action="{{ route('admin.catalog.attributes.update', [$category, $attribute]) }}" style="border-bottom:1px solid #f1f1f1;padding:10px 0">
                @csrf
                @method('PATCH')
                <div class="row">
                    <div>
                        <label>عنوان</label>
                        <input name="label_fa" value="{{ $attribute->label_fa }}" required maxlength="120">
                    </div>
                    <div>
                        <label>کد</label>
                        <input name="code" value="{{ $attribute->code }}" maxlength="64" dir="ltr">
                    </div>
                    <div>
                        <label>نوع</label>
                        <select name="type">
                            @foreach ($types as $type)
                                <option value="{{ $type }}" @selected($attribute->type === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label>یکا</label>
                        <input name="unit" value="{{ $attribute->unit }}" maxlength="24">
                    </div>
                </div>
                <div class="row" style="margin-top:8px">
                    <div>
                        <label>گزینه‌ها (برای نوع select، با کاما)</label>
                        <input name="options" value="{{ is_array($attribute->options) ? implode(', ', $attribute->options) : '' }}">
                    </div>
                    <div>
                        <label>ترتیب</label>
                        <input type="number" min="0" name="sort_order" value="{{ $attribute->sort_order }}">
                    </div>
                    <div style="display:flex;align-items:flex-end;gap:14px">
                        <label style="display:flex;gap:6px;align-items:center;margin:0">
                            <input type="checkbox" name="is_filterable" value="1" style="width:auto" @checked($attribute->is_filterable)> فیلتر
                        </label>
                        <label style="display:flex;gap:6px;align-items:center;margin:0">
                            <input type="checkbox" name="is_required" value="1" style="width:auto" @checked($attribute->is_required)> الزامی
                        </label>
                    </div>
                </div>
                <div class="actions" style="margin-top:8px">
                    <button class="button" type="submit">ذخیرهٔ ویژگی</button>
                </div>
            </form>
            <form method="post" action="{{ route('admin.catalog.attributes.destroy', [$category, $attribute]) }}" style="margin:4px 0 10px">
                @csrf
                @method('DELETE')
                <button class="button danger" type="submit">حذف ویژگی</button>
            </form>
        @empty
            <p class="muted">ویژگی‌ای برای این دسته تعریف نشده است.</p>
        @endforelse

        <h2 style="margin-top:18px">افزودن ویژگی</h2>
        <form method="post" action="{{ route('admin.catalog.attributes.store', $category) }}">
            @csrf
            <div class="row">
                <div>
                    <label>عنوان</label>
                    <input name="label_fa" required maxlength="120">
                </div>
                <div>
                    <label>کد (اختیاری)</label>
                    <input name="code" maxlength="64" dir="ltr">
                </div>
                <div>
                    <label>نوع</label>
                    <select name="type">
                        @foreach ($types as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>یکا</label>
                    <input name="unit" maxlength="24" placeholder="mm">
                </div>
            </div>
            <div class="row" style="margin-top:8px">
                <div>
                    <label>گزینه‌ها (select، با کاما)</label>
                    <input name="options">
                </div>
                <div style="display:flex;align-items:flex-end;gap:14px">
                    <label style="display:flex;gap:6px;align-items:center;margin:0">
                        <input type="checkbox" name="is_filterable" value="1" style="width:auto" checked> فیلتر
                    </label>
                    <label style="display:flex;gap:6px;align-items:center;margin:0">
                        <input type="checkbox" name="is_required" value="1" style="width:auto"> الزامی
                    </label>
                </div>
            </div>
            <button class="button" type="submit" style="margin-top:10px">افزودن ویژگی</button>
        </form>
    </div>
@endsection
