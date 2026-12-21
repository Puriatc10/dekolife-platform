<x-layouts.panel :title="$title" :panel="$panel">
    @php
        /** @var \App\Modules\Catalog\Domain\Models\Product|null $product */
        $roleCases = \App\Modules\Identity\Domain\RoleCode::cases();
        $imageRows = $product ? $product->media->where('type', 'image')->values() : collect();
        $videoRows = old('videos', $product ? $product->media->where('type', 'video')->map(fn ($m) => [
            'url' => $m->url, 'poster_url' => $m->poster_url, 'alt' => $m->alt,
        ])->values()->all() : []);
        $specRows = old('specs', $product ? $product->specs->map(fn ($s) => ['label' => $s->label, 'value' => $s->value])->all() : []);
        $variantRows = old('variants', $product ? $product->variants->map(fn ($v) => [
            'title' => $v->title, 'sku' => $v->sku, 'on_hand' => null,
        ])->all() : []);
        $videoRows = array_values(array_pad($videoRows, max(1, count($videoRows)), ['url' => '']));
        $specRows = array_values(array_pad($specRows, max(5, count($specRows)), ['label' => '']));
        $variantRows = array_values(array_pad($variantRows, max(3, count($variantRows)), ['title' => '']));
        $backRoute = $panel === 'admin' ? route('admin.catalog.products.index') : route('supplier.products.index');
        $mediaStoreRoute = $panel === 'admin' ? 'admin.catalog.products.media.store' : 'supplier.products.media.store';
        $mediaDestroyRoute = $panel === 'admin' ? 'admin.catalog.products.media.destroy' : 'supplier.products.media.destroy';
    @endphp

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">{{ $title }}</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600">
                    قیمت هر سطح کاربری جدا ثبت می‌شود؛ قیمت «مصرف‌کننده» پیش‌فرض و الزامی است و سطح‌های دیگر
                    در صورت خالی‌بودن با برچسب «تعیین نشده» در همین فرم دیده می‌شوند.
                </p>
            </div>
            <x-ui.button :href="$backRoute" variant="secondary" size="sm" icon="arrow-right">بازگشت</x-ui.button>
        </div>

        <form method="post" action="{{ $action }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @if ($product)
                @method('PATCH')
            @endif

            <x-ui.card title="اطلاعات اصلی محصول">
                <div class="space-y-4">
                    @if ($panel === 'admin')
                        <x-ui.input name="supplier_id" label="تأمین‌کننده" select required>
                            <option value="">— انتخاب —</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $product?->supplier_id) === (int) $supplier->id)>
                                    {{ $supplier->name }} — {{ $supplier->mobile }}
                                </option>
                            @endforeach
                        </x-ui.input>
                    @endif

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <x-ui.input name="name" label="نام محصول" :value="$product?->name" required maxlength="200" />
                        <x-ui.input name="sku" label="کد کالا (SKU)" :value="$product?->sku" required maxlength="64" dir="ltr" />
                        <x-ui.input name="slug" label="نشانی (slug) — لاتین، اختیاری" :value="$product?->slug" maxlength="160" dir="ltr" />
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <x-ui.input name="category_id" label="دسته‌بندی" select required>
                            <option value="">— انتخاب —</option>
                            @foreach ($categories as $id => $label)
                                <option value="{{ $id }}" @selected((int) old('category_id', $product?->category_id) === (int) $id)>{{ $label }}</option>
                            @endforeach
                        </x-ui.input>

                        <x-ui.input name="brand_id" label="برند" select>
                            <option value="">بدون برند</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}" @selected((int) old('brand_id', $product?->brand_id) === (int) $brand->id)>{{ $brand->name_fa }}</option>
                            @endforeach
                        </x-ui.input>

                        <x-ui.input name="status" label="وضعیت" select>
                            @foreach (\App\Modules\Catalog\Domain\Models\Product::STATUSES as $status)
                                <option value="{{ $status }}" @selected(old('status', $product?->status ?? 'draft') === $status)>{{ \App\Shared\PersianFormat::statusMeta($status)['label'] }}</option>
                            @endforeach
                        </x-ui.input>
                    </div>

                    <x-ui.input name="short_description" label="توضیح کوتاه" :value="$product?->short_description" maxlength="500" />
                    <x-ui.input name="description" label="توضیح کامل" :value="$product?->description" textarea rows="5" />
                </div>
            </x-ui.card>

            <x-ui.card title="قیمت هر سطح کاربری (تومان)" padding="none">
                <x-ui.table class="rounded-none border-0" caption="جدول قیمت‌گذاری به تفکیک سطح کاربری">
                    <thead>
                    <tr>
                        <th>سطح</th>
                        <th>مبلغ (تومان)</th>
                        <th>تخفیف (٪)</th>
                        <th>یادداشت</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($roleCases as $role)
                        @php($row = $priceRows[$role->value] ?? [])
                        <tr>
                            <td>
                                <span class="font-semibold text-neutral-900">{{ $role->labelFa() }}</span>
                                <span class="numeric-ltr ms-1 text-xs text-neutral-600">{{ $role->value }}</span>
                            </td>
                            <td class="min-w-[160px]">
                                <input
                                    type="number"
                                    min="0"
                                    step="1"
                                    name="prices[{{ $role->value }}][amount]"
                                    aria-label="مبلغ {{ $role->labelFa() }}"
                                    value="{{ old('prices.'.$role->value.'.amount', $row['amount'] ?? '') }}"
                                    @if ($role->value === 'consumer') required @endif
                                    class="dk-input min-h-10 tabular-nums"
                                >
                            </td>
                            <td class="min-w-[110px]">
                                <input
                                    type="number"
                                    min="0"
                                    max="90"
                                    step="1"
                                    name="prices[{{ $role->value }}][discount_percent]"
                                    aria-label="تخفیف {{ $role->labelFa() }}"
                                    value="{{ old('prices.'.$role->value.'.discount_percent', $row['discount_percent'] ?? 0) }}"
                                    class="dk-input min-h-10 tabular-nums"
                                >
                            </td>
                            <td class="text-xs text-neutral-600">
                                @if ($role->value === 'consumer')
                                    پیش‌فرض و الزامی
                                @elseif (! isset($row['amount']))
                                    تعیین نشده
                                @else
                                    ثبت‌شده
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-ui.table>
            </x-ui.card>

            <x-ui.card title="{{ $attributes->isNotEmpty() ? 'ویژگی‌های دستهٔ «'.$category?->name_fa.'»' : 'ویژگی‌های دسته‌بندی' }}">
                @if ($attributes->isNotEmpty())
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($attributes as $attribute)
                            @php($current = old('attributes.'.$attribute->code, isset($attributeValues[$attribute->code]) ? $attributeValues[$attribute->code]->rawValue() : ''))
                            <div class="dk-field">
                                <label for="attr-{{ $attribute->code }}" class="dk-label">
                                    {{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}
                                    @if ($attribute->is_required) <span class="dk-label-req">*</span> @endif
                                </label>
                                @if ($attribute->type === 'select')
                                    <select id="attr-{{ $attribute->code }}" name="attributes[{{ $attribute->code }}]" class="dk-select">
                                        <option value="">—</option>
                                        @foreach ((array) $attribute->options as $option)
                                            <option value="{{ $option }}" @selected($current === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($attribute->type === 'boolean')
                                    <select id="attr-{{ $attribute->code }}" name="attributes[{{ $attribute->code }}]" class="dk-select">
                                        <option value="">—</option>
                                        <option value="1" @selected((string) $current === '1')>دارد</option>
                                        <option value="0" @selected((string) $current === '0')>ندارد</option>
                                    </select>
                                @elseif ($attribute->type === 'number')
                                    <input id="attr-{{ $attribute->code }}" type="number" step="any" name="attributes[{{ $attribute->code }}]" value="{{ $current }}" class="dk-input">
                                @else
                                    <input id="attr-{{ $attribute->code }}" name="attributes[{{ $attribute->code }}]" value="{{ $current }}" class="dk-input">
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="m-0 text-sm text-neutral-600">
                        برای این دسته ویژگی‌ای تعریف نشده است؛ ادمین می‌تواند از «دسته‌بندی‌ها → ویرایش» ویژگی اضافه کند.
                    </p>
                @endif
            </x-ui.card>

            <x-ui.card title="انبار">
                <div class="max-w-sm">
                    <x-ui.input
                        name="stock"
                        type="number"
                        min="0"
                        step="1"
                        label="موجودی فعلی (عدد)"
                        :value="$stock"
                        hint="مقدار وارد‌شده «جایگزین» موجودی می‌شود، نه اضافه به آن؛ هر تغییر در گزارش انبار ثبت می‌شود."
                    />
                </div>
            </x-ui.card>

            <x-ui.card title="تصاویر محصول (گالری)">
                <div class="space-y-3">
                    <p class="m-0 text-sm text-neutral-600">
                        فقط تصویر JPEG، PNG یا WebP — هر فایل حداکثر ۵ مگابایت، حداکثر ۱۰ تصویر برای هر محصول.
                        تصویر کاور در کارت محصول و صفحهٔ محصول نمایش داده می‌شود.
                    </p>

                    @if ($product && $imageRows->isNotEmpty())
                        <div class="space-y-3">
                            @foreach ($imageRows as $media)
                                @php([$imgWidth, $imgHeight] = $media->dimensions(80))
                                <div class="grid grid-cols-1 items-center gap-3 border-b border-neutral-200 pb-3 last:border-0 last:pb-0 md:grid-cols-12">
                                    <div class="md:col-span-2">
                                        <img
                                            src="{{ $media->thumbUrl() }}"
                                            alt="{{ $media->alt ?? $product->name }}"
                                            width="{{ $imgWidth }}"
                                            height="{{ $imgHeight }}"
                                            loading="lazy"
                                            class="h-20 w-20 rounded-lg border border-neutral-200 object-cover"
                                        >
                                    </div>
                                    <div class="md:col-span-5">
                                        <label for="media-alt-{{ $media->id }}" class="dk-label mb-1 block">متن جایگزین (alt)</label>
                                        <input
                                            id="media-alt-{{ $media->id }}"
                                            name="existing_images[{{ $media->id }}][alt]"
                                            value="{{ old('existing_images.'.$media->id.'.alt', $media->alt) }}"
                                            maxlength="200"
                                            class="dk-input min-h-10"
                                        >
                                    </div>
                                    <div class="md:col-span-2">
                                        <label for="media-order-{{ $media->id }}" class="dk-label mb-1 block">ترتیب</label>
                                        <input
                                            id="media-order-{{ $media->id }}"
                                            type="number"
                                            min="0"
                                            max="9999"
                                            name="existing_images[{{ $media->id }}][sort_order]"
                                            value="{{ old('existing_images.'.$media->id.'.sort_order', $media->sort_order) }}"
                                            class="dk-input min-h-10 tabular-nums"
                                        >
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="inline-flex items-center gap-2 text-sm text-neutral-800">
                                            <input
                                                type="radio"
                                                name="cover_media_id"
                                                value="{{ $media->id }}"
                                                @checked((string) old('cover_media_id', $media->is_cover ? $media->id : '') === (string) $media->id)
                                                class="h-4 w-4"
                                            >
                                            <span>تصویر کاور</span>
                                        </label>
                                    </div>
                                    <div class="md:col-span-1">
                                        <button
                                            type="submit"
                                            form="delete-media-{{ $media->id }}"
                                            class="dk-btn dk-btn-danger min-h-9 px-2.5 text-xs"
                                        >حذف</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="m-0 text-xs text-neutral-600">
                            برای جابه‌جایی تصاویر، عدد «ترتیب» را تغییر دهید و فرم را ذخیره کنید.
                        </p>
                    @elseif (! $product)
                        <div>
                            <label for="product-images" class="dk-label mb-1 block">انتخاب تصاویر (چند فایل مجاز است)</label>
                            <input
                                id="product-images"
                                type="file"
                                name="images[]"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                class="dk-input min-h-10"
                            >
                            <p class="m-0 mt-1 text-xs text-neutral-600">
                                پس از ثبت محصول می‌توانید متن جایگزین، ترتیب و تصویر کاور را تعیین کنید.
                            </p>
                        </div>
                    @else
                        <p class="m-0 text-sm text-neutral-600">هنوز تصویری برای این محصول بارگذاری نشده است.</p>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="ویدئوی محصول (نشانی آپارات یا یوتیوب)">
                <div class="space-y-3">
                    @foreach ($videoRows as $index => $video)
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            <div class="md:col-span-6">
                                <label for="video-url-{{ $index }}" class="dk-label mb-1 block">نشانی ویدئو (https)</label>
                                <input
                                    id="video-url-{{ $index }}"
                                    name="videos[{{ $index }}][url]"
                                    value="{{ $video['url'] ?? '' }}"
                                    dir="ltr"
                                    placeholder="https://www.aparat.com/v/…"
                                    class="dk-input numeric-ltr min-h-10"
                                >
                            </div>
                            <div class="md:col-span-3">
                                <label for="video-poster-{{ $index }}" class="dk-label mb-1 block">پوستر (نشانی https، اختیاری)</label>
                                <input
                                    id="video-poster-{{ $index }}"
                                    name="videos[{{ $index }}][poster_url]"
                                    value="{{ $video['poster_url'] ?? '' }}"
                                    dir="ltr"
                                    class="dk-input numeric-ltr min-h-10"
                                >
                            </div>
                            <div class="md:col-span-3">
                                <label for="video-alt-{{ $index }}" class="dk-label mb-1 block">متن جایگزین</label>
                                <input
                                    id="video-alt-{{ $index }}"
                                    name="videos[{{ $index }}][alt]"
                                    value="{{ $video['alt'] ?? '' }}"
                                    maxlength="200"
                                    class="dk-input min-h-10"
                                >
                            </div>
                        </div>
                    @endforeach
                    <p class="m-0 text-xs text-neutral-600">
                        ویدئو فقط به‌صورت لینک https از aparat.com یا youtube.com پذیرفته می‌شود؛ بارگذاری فایل ویدئو
                        در این نسخه پشتیبانی نمی‌شود.
                    </p>
                </div>
            </x-ui.card>

            <x-ui.card title="مشخصات فنی">
                <div class="space-y-3">
                    @foreach ($specRows as $index => $spec)
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            <div class="md:col-span-4">
                                <label class="dk-label mb-1 block">عنوان</label>
                                <input name="specs[{{ $index }}][label]" value="{{ $spec['label'] ?? '' }}" maxlength="120" class="dk-input min-h-10">
                            </div>
                            <div class="md:col-span-8">
                                <label class="dk-label mb-1 block">مقدار</label>
                                <input name="specs[{{ $index }}][value]" value="{{ $spec['value'] ?? '' }}" maxlength="500" class="dk-input min-h-10">
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.card title="تنوع‌ها (اختیاری)">
                <div class="space-y-3">
                    @foreach ($variantRows as $index => $variant)
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                            <div>
                                <label class="dk-label mb-1 block">عنوان</label>
                                <input name="variants[{{ $index }}][title]" value="{{ $variant['title'] ?? '' }}" maxlength="160" class="dk-input min-h-10">
                            </div>
                            <div>
                                <label class="dk-label mb-1 block">SKU تنوع</label>
                                <input name="variants[{{ $index }}][sku]" value="{{ $variant['sku'] ?? '' }}" maxlength="64" dir="ltr" class="dk-input numeric-ltr min-h-10">
                            </div>
                            <div>
                                <label class="dk-label mb-1 block">موجودی تنوع</label>
                                <input type="number" min="0" step="1" name="variants[{{ $index }}][on_hand]" value="{{ $variant['on_hand'] ?? '' }}" class="dk-input min-h-10">
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" variant="primary" size="lg" icon="check-circle">
                    {{ $product ? 'ذخیرهٔ تغییرات' : 'ثبت محصول' }}
                </x-ui.button>
                <x-ui.button :href="$backRoute" variant="secondary" size="lg">بازگشت</x-ui.button>
            </div>
        </form>

        @if ($product)
            <x-ui.card title="بارگذاری تصویر جدید">
                <form method="post" action="{{ route($mediaStoreRoute, $product) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <div>
                        <label for="upload-images" class="dk-label mb-1 block">انتخاب تصاویر (چند فایل مجاز است)</label>
                        <input
                            id="upload-images"
                            type="file"
                            name="images[]"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                            required
                            class="dk-input min-h-10"
                        >
                        <p class="m-0 mt-1 text-xs text-neutral-600">
                            فایل‌ها در سرور بازبینی و بازکدگذاری می‌شوند؛ نام اصلی فایل ذخیره نمی‌شود.
                        </p>
                    </div>
                    <x-ui.button type="submit" variant="primary" size="sm" icon="plus">بارگذاری تصاویر</x-ui.button>
                </form>
            </x-ui.card>

            @foreach ($imageRows as $media)
                <form id="delete-media-{{ $media->id }}" method="post" action="{{ route($mediaDestroyRoute, [$product, $media]) }}" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endforeach

            <x-ui.card title="بایگانی محصول">
                <form method="post" action="{{ $panel === 'admin' ? route('admin.catalog.products.destroy', $product) : route('supplier.products.destroy', $product) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" variant="danger" icon="archive">بایگانی محصول</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.panel>
