@extends('catalog::layouts.panel')

@section('title', $title)

@php
    /** @var \App\Modules\Catalog\Domain\Models\Product|null $product */
    $roleCases = \App\Modules\Identity\Domain\RoleCode::cases();
    $mediaRows = old('media', $product ? $product->media->map(fn ($m) => [
        'type' => $m->type, 'url' => $m->url, 'poster_url' => $m->poster_url, 'alt' => $m->alt,
    ])->all() : []);
    $specRows = old('specs', $product ? $product->specs->map(fn ($s) => ['label' => $s->label, 'value' => $s->value])->all() : []);
    $variantRows = old('variants', $product ? $product->variants->map(fn ($v) => [
        'title' => $v->title, 'sku' => $v->sku, 'on_hand' => null,
    ])->all() : []);
    $mediaRows = array_values(array_pad($mediaRows, max(3, count($mediaRows)), ['type' => 'image']));
    $specRows = array_values(array_pad($specRows, max(5, count($specRows)), ['label' => '']));
    $variantRows = array_values(array_pad($variantRows, max(3, count($variantRows)), ['title' => '']));
@endphp

@section('content')
    <div class="card">
        <h1>{{ $title }}</h1>
        <p class="muted" style="margin-top:-6px">
            قیمت هر سطح کاربری جدا ثبت می‌شود؛ قیمت «مصرف‌کننده» پیش‌فرض و الزامی است و سطح‌های دیگر
            در صورت خالی‌بودن با برچسب «تعیین نشده» در همین فرم دیده می‌شوند.
        </p>

        <form method="post" action="{{ $action }}">
            @csrf
            @if ($product)
                @method('PATCH')
            @endif

            @if ($panel === 'admin')
                <label for="supplier_id">تأمین‌کننده</label>
                <select id="supplier_id" name="supplier_id" required>
                    <option value="">— انتخاب —</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $product?->supplier_id) === (int) $supplier->id)>
                            {{ $supplier->name }} — {{ $supplier->mobile }}
                        </option>
                    @endforeach
                </select>
            @endif

            <div class="row">
                <div>
                    <label for="name">نام محصول</label>
                    <input id="name" name="name" value="{{ old('name', $product?->name) }}" required maxlength="200">
                </div>
                <div>
                    <label for="sku">کد کالا (SKU)</label>
                    <input id="sku" name="sku" value="{{ old('sku', $product?->sku) }}" required maxlength="64">
                </div>
                <div>
                    <label for="slug">نشانی (slug) — لاتین، اختیاری</label>
                    <input id="slug" name="slug" value="{{ old('slug', $product?->slug) }}" maxlength="160" dir="ltr">
                </div>
            </div>

            <div class="row">
                <div>
                    <label for="category_id">دسته‌بندی</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">— انتخاب —</option>
                        @foreach ($categories as $id => $label)
                            <option value="{{ $id }}" @selected((int) old('category_id', $product?->category_id) === (int) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="brand_id">برند</label>
                    <select id="brand_id" name="brand_id">
                        <option value="">بدون برند</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->id }}" @selected((int) old('brand_id', $product?->brand_id) === (int) $brand->id)>{{ $brand->name_fa }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="status">وضعیت</label>
                    <select id="status" name="status">
                        @foreach (\App\Modules\Catalog\Domain\Models\Product::STATUSES as $status)
                            <option value="{{ $status }}" @selected(old('status', $product?->status ?? 'draft') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <label for="short_description">توضیح کوتاه</label>
            <input id="short_description" name="short_description" maxlength="500"
                   value="{{ old('short_description', $product?->short_description) }}">

            <label for="description">توضیح کامل</label>
            <textarea id="description" name="description" rows="5">{{ old('description', $product?->description) }}</textarea>

            <h2 style="margin-top:22px">قیمت هر سطح کاربری (تومان)</h2>
            <table>
                <thead>
                <tr><th>سطح</th><th>مبلغ</th><th>تخفیف (٪)</th><th></th></tr>
                </thead>
                <tbody>
                @foreach ($roleCases as $role)
                    @php($row = $priceRows[$role->value] ?? [])
                    <tr>
                        <td>{{ $role->labelFa() }} <span class="muted" dir="ltr">{{ $role->value }}</span></td>
                        <td>
                            <input type="number" min="0" step="1" name="prices[{{ $role->value }}][amount]"
                                   value="{{ old('prices.'.$role->value.'.amount', $row['amount'] ?? '') }}"
                                   @if ($role->value === 'consumer') required @endif>
                        </td>
                        <td>
                            <input type="number" min="0" max="90" step="1" name="prices[{{ $role->value }}][discount_percent]"
                                   value="{{ old('prices.'.$role->value.'.discount_percent', $row['discount_percent'] ?? 0) }}">
                        </td>
                        <td class="muted">
                            @if ($role->value === 'consumer')
                                پیش‌فرض و الزامی
                            @elseif (! isset($row['amount']))
                                تعیین نشده
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if ($attributes->isNotEmpty())
                <h2 style="margin-top:22px">ویژگی‌های دستهٔ «{{ $category?->name_fa }}»</h2>
                <div class="row">
                    @foreach ($attributes as $attribute)
                        @php($current = old('attributes.'.$attribute->code, isset($attributeValues[$attribute->code]) ? $attributeValues[$attribute->code]->rawValue() : ''))
                        <div>
                            <label for="attr-{{ $attribute->code }}">
                                {{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}
                                @if ($attribute->is_required) <span style="color:#b91c1c">*</span> @endif
                            </label>
                            @if ($attribute->type === 'select')
                                <select id="attr-{{ $attribute->code }}" name="attributes[{{ $attribute->code }}]">
                                    <option value="">—</option>
                                    @foreach ((array) $attribute->options as $option)
                                        <option value="{{ $option }}" @selected($current === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            @elseif ($attribute->type === 'boolean')
                                <select id="attr-{{ $attribute->code }}" name="attributes[{{ $attribute->code }}]">
                                    <option value="">—</option>
                                    <option value="1" @selected((string) $current === '1')>دارد</option>
                                    <option value="0" @selected((string) $current === '0')>ندارد</option>
                                </select>
                            @elseif ($attribute->type === 'number')
                                <input id="attr-{{ $attribute->code }}" type="number" step="any" name="attributes[{{ $attribute->code }}]"
                                       value="{{ $current }}">
                            @else
                                <input id="attr-{{ $attribute->code }}" name="attributes[{{ $attribute->code }}]" value="{{ $current }}">
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <p class="muted" style="margin-top:18px">
                    برای این دسته ویژگی‌ای تعریف نشده است؛ ادمین می‌تواند از «دسته‌بندی‌ها → ویرایش» ویژگی اضافه کند.
                </p>
            @endif

            <h2 style="margin-top:22px">گالری (تصویر یا ویدئو با نشانی)</h2>
            @foreach ($mediaRows as $index => $media)
                <div class="row" style="margin-bottom:8px">
                    <div>
                        <label>نوع</label>
                        <select name="media[{{ $index }}][type]">
                            <option value="image" @selected(($media['type'] ?? 'image') === 'image')>تصویر</option>
                            <option value="video" @selected(($media['type'] ?? '') === 'video')>ویدئو</option>
                        </select>
                    </div>
                    <div style="grid-column: span 2">
                        <label>نشانی</label>
                        <input name="media[{{ $index }}][url]" value="{{ $media['url'] ?? '' }}" dir="ltr" placeholder="https://…">
                    </div>
                    <div>
                        <label>پوستر ویدئو</label>
                        <input name="media[{{ $index }}][poster_url]" value="{{ $media['poster_url'] ?? '' }}" dir="ltr">
                    </div>
                </div>
            @endforeach

            <h2 style="margin-top:22px">مشخصات فنی</h2>
            @foreach ($specRows as $index => $spec)
                <div class="row" style="margin-bottom:8px">
                    <div>
                        <label>عنوان</label>
                        <input name="specs[{{ $index }}][label]" value="{{ $spec['label'] ?? '' }}" maxlength="120">
                    </div>
                    <div style="grid-column: span 2">
                        <label>مقدار</label>
                        <input name="specs[{{ $index }}][value]" value="{{ $spec['value'] ?? '' }}" maxlength="500">
                    </div>
                </div>
            @endforeach

            <h2 style="margin-top:22px">انبار</h2>
            <div class="row">
                <div>
                    <label for="stock">موجودی فعلی (عدد)</label>
                    <input id="stock" type="number" min="0" step="1" name="stock" value="{{ old('stock', $stock) }}">
                    <p class="muted" style="margin:6px 0 0">
                        مقدار وارد‌شده «جایگزین» موجودی می‌شود، نه اضافه به آن؛ هر تغییر در گزارش انبار ثبت می‌شود.
                    </p>
                </div>
            </div>

            <h2 style="margin-top:22px">تنوع‌ها (اختیاری)</h2>
            @foreach ($variantRows as $index => $variant)
                <div class="row" style="margin-bottom:8px">
                    <div>
                        <label>عنوان</label>
                        <input name="variants[{{ $index }}][title]" value="{{ $variant['title'] ?? '' }}" maxlength="160">
                    </div>
                    <div>
                        <label>SKU تنوع</label>
                        <input name="variants[{{ $index }}][sku]" value="{{ $variant['sku'] ?? '' }}" maxlength="64" dir="ltr">
                    </div>
                    <div>
                        <label>موجودی تنوع</label>
                        <input type="number" min="0" step="1" name="variants[{{ $index }}][on_hand]" value="{{ $variant['on_hand'] ?? '' }}">
                    </div>
                </div>
            @endforeach

            <div style="display:flex;gap:10px;margin-top:20px">
                <button class="button" type="submit">{{ $product ? 'ذخیرهٔ تغییرات' : 'ثبت محصول' }}</button>
                <a class="button ghost" href="{{ $panel === 'admin' ? route('admin.catalog.products.index') : route('supplier.products.index') }}">بازگشت</a>
            </div>
        </form>

        @if ($product)
            <form method="post" style="margin-top:14px"
                  action="{{ $panel === 'admin' ? route('admin.catalog.products.destroy', $product) : route('supplier.products.destroy', $product) }}">
                @csrf
                @method('DELETE')
                <button class="button danger" type="submit">بایگانی محصول</button>
            </form>
        @endif
    </div>
@endsection
