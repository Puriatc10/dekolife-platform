<x-layouts.panel title="دسته‌بندی‌ها" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">دسته‌بندی‌ها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">درخت حداکثر سه سطح دارد؛ حذف دسته‌ای که محصول یا زیرمجموعه دارد رد می‌شود.</p>
        </div>

        <x-ui.card title="افزودن دسته‌بندی جدید">
            <form method="post" action="{{ route('admin.catalog.categories.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                    <x-ui.input name="name_fa" label="نام" required maxlength="160" />
                    <x-ui.input name="slug" label="نشانی (slug، لاتین)" maxlength="120" dir="ltr" placeholder="wall-finish" />
                    <x-ui.input name="parent_id" label="والد" select>
                        <option value="">— بدون والد (ریشه) —</option>
                        @foreach ($options as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.input>
                    <x-ui.input name="sort_order" label="ترتیب" type="number" min="0" value="0" />
                </div>
                <label class="inline-flex items-center gap-2 text-sm font-medium text-neutral-700">
                    <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 accent-brand-600">
                    <span>فعال</span>
                </label>
                <div>
                    <x-ui.button type="submit" variant="primary" icon="plus">افزودن دسته‌بندی</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.table caption="فهرست دسته‌بندی‌ها">
            <thead>
            <tr>
                <th>نام</th>
                <th>slug</th>
                <th class="dk-num">محصولات</th>
                <th class="dk-num">ویژگی‌ها</th>
                <th>وضعیت</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($categories as $category)
                <tr>
                    <td style="padding-inline-start:{{ 16 + $category->depth * 22 }}px" class="font-semibold text-neutral-900">
                        {{ $category->name_fa }}
                    </td>
                    <td><span class="numeric-ltr text-xs text-neutral-600">{{ $category->slug }}</span></td>
                    <td class="dk-num">{{ \App\Shared\PersianFormat::number((int) $category->products_count) }}</td>
                    <td class="dk-num">{{ \App\Shared\PersianFormat::number($category->attributes->count()) }}</td>
                    <td><x-ui.badge :status="$category->is_active ? 'active' : 'inactive'" /></td>
                    <td>
                        <div class="flex items-center gap-1.5">
                            <x-ui.button :href="route('admin.catalog.categories.edit', $category)" variant="secondary" size="sm">ویرایش</x-ui.button>
                            <form method="post" action="{{ route('admin.catalog.categories.destroy', $category) }}" class="m-0">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="danger" size="sm">حذف</x-ui.button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-8 text-center text-neutral-600">دسته‌بندی‌ای ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>
    </div>
</x-layouts.panel>
