<x-layouts.panel :title="'ویرایش '.$category->name_fa" panel="admin">
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">ویرایش «{{ $category->name_fa }}»</h1>
            <x-ui.button :href="route('admin.catalog.categories.index')" variant="secondary" size="sm" icon="arrow-right">بازگشت</x-ui.button>
        </div>

        <x-ui.card title="مشخصات دسته‌بندی">
            <form method="post" action="{{ route('admin.catalog.categories.update', $category) }}" class="space-y-4">
                @csrf
                @method('PATCH')
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <x-ui.input name="name_fa" label="نام" :value="$category->name_fa" required maxlength="160" />
                    <x-ui.input name="slug" label="نشانی (slug)" :value="$category->slug" maxlength="120" dir="ltr" hint="با تغییر slug، نشانی قبلی به نشانی جدید هدایت می‌شود." />
                    <x-ui.input name="parent_id" label="والد" select>
                        <option value="">— بدون والد —</option>
                        @foreach ($categories as $id => $label)
                            @continue((int) $id === (int) $category->id)
                            <option value="{{ $id }}" @selected((int) old('parent_id', $category->parent_id) === (int) $id)>{{ $label }}</option>
                        @endforeach
                    </x-ui.input>
                    <x-ui.input name="sort_order" label="ترتیب" type="number" min="0" :value="$category->sort_order" />
                </div>
                <label class="inline-flex items-center gap-2 text-sm font-medium text-neutral-700">
                    <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-brand-600" @checked($category->is_active)>
                    <span>فعال</span>
                </label>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" variant="primary" icon="check-circle">ذخیره</x-ui.button>
                    <x-ui.button :href="route('admin.catalog.categories.index')" variant="secondary">بازگشت</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card title="ویژگی‌های فیلترپذیر این دسته">
            <div class="space-y-5">
                @forelse ($attributes as $attribute)
                    <div class="border-b border-neutral-200 pb-5 last:border-0 last:pb-0">
                        <form method="post" action="{{ route('admin.catalog.attributes.update', [$category, $attribute]) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                                <div>
                                    <label class="dk-label mb-1 block">عنوان</label>
                                    <input name="label_fa" value="{{ $attribute->label_fa }}" required maxlength="120" class="dk-input min-h-10">
                                </div>
                                <div>
                                    <label class="dk-label mb-1 block">کد</label>
                                    <input name="code" value="{{ $attribute->code }}" maxlength="64" dir="ltr" class="dk-input numeric-ltr min-h-10">
                                </div>
                                <div>
                                    <label class="dk-label mb-1 block">نوع</label>
                                    <select name="type" class="dk-select min-h-10">
                                        @foreach ($types as $type)
                                            <option value="{{ $type }}" @selected($attribute->type === $type)>{{ $type }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="dk-label mb-1 block">یکا</label>
                                    <input name="unit" value="{{ $attribute->unit }}" maxlength="24" class="dk-input min-h-10">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                                <div class="md:col-span-2">
                                    <label class="dk-label mb-1 block">گزینه‌ها (برای نوع select، با کاما)</label>
                                    <input name="options" value="{{ is_array($attribute->options) ? implode(', ', $attribute->options) : '' }}" class="dk-input min-h-10">
                                </div>
                                <div>
                                    <label class="dk-label mb-1 block">ترتیب</label>
                                    <input type="number" min="0" name="sort_order" value="{{ $attribute->sort_order }}" class="dk-input min-h-10">
                                </div>
                                <div class="flex items-end gap-4 pb-2">
                                    <label class="inline-flex items-center gap-1.5 text-xs font-medium text-neutral-700">
                                        <input type="checkbox" name="is_filterable" value="1" class="h-4 w-4 accent-brand-600" @checked($attribute->is_filterable)>
                                        <span>فیلتر</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 text-xs font-medium text-neutral-700">
                                        <input type="checkbox" name="is_required" value="1" class="h-4 w-4 accent-brand-600" @checked($attribute->is_required)>
                                        <span>الزامی</span>
                                    </label>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button type="submit" variant="primary" size="sm">ذخیرهٔ ویژگی</x-ui.button>
                            </div>
                        </form>
                        <form method="post" action="{{ route('admin.catalog.attributes.destroy', [$category, $attribute]) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="danger" size="sm">حذف ویژگی</x-ui.button>
                        </form>
                    </div>
                @empty
                    <p class="m-0 text-sm text-neutral-600">ویژگی‌ای برای این دسته تعریف نشده است.</p>
                @endforelse
            </div>
        </x-ui.card>

        <x-ui.card title="افزودن ویژگی جدید">
            <form method="post" action="{{ route('admin.catalog.attributes.store', $category) }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                    <x-ui.input name="label_fa" label="عنوان" required maxlength="120" />
                    <x-ui.input name="code" label="کد (اختیاری)" maxlength="64" dir="ltr" />
                    <x-ui.input name="type" label="نوع" select>
                        @foreach ($types as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </x-ui.input>
                    <x-ui.input name="unit" label="یکا" maxlength="24" placeholder="mm" />
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <x-ui.input name="options" label="گزینه‌ها (select، با کاما)" />
                    <div class="flex items-end gap-5 pb-2.5">
                        <label class="inline-flex items-center gap-2 text-sm font-medium text-neutral-700">
                            <input type="checkbox" name="is_filterable" value="1" checked class="h-4 w-4 accent-brand-600">
                            <span>فیلتر</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-sm font-medium text-neutral-700">
                            <input type="checkbox" name="is_required" value="1" class="h-4 w-4 accent-brand-600">
                            <span>الزامی</span>
                        </label>
                    </div>
                </div>
                <x-ui.button type="submit" variant="primary" icon="plus">افزودن ویژگی</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</x-layouts.panel>
