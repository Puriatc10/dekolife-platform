<x-layouts.panel title="برندها" panel="admin">
    <div class="space-y-5">
        <div>
            <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">برندها</h1>
            <p class="m-0 mt-1 text-sm text-neutral-600">برند یک فیلتر سراسری است؛ برندی که محصول دارد حذف نمی‌شود، غیرفعال می‌شود.</p>
        </div>

        <x-ui.card title="افزودن برند جدید">
            <form method="post" action="{{ route('admin.catalog.brands.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <x-ui.input name="name_fa" label="نام فارسی" required maxlength="160" />
                    <x-ui.input name="name_en" label="نام لاتین" maxlength="160" dir="ltr" />
                    <x-ui.input name="slug" label="slug (اختیاری)" maxlength="120" dir="ltr" />
                </div>
                <x-ui.button type="submit" variant="primary" icon="plus">افزودن برند</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.table caption="فهرست برندها">
            <thead>
            <tr>
                <th>ویرایش نام</th>
                <th>slug</th>
                <th class="dk-num">محصولات</th>
                <th>وضعیت</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($brands as $brand)
                <tr>
                    <td class="min-w-[340px]">
                        <form method="post" action="{{ route('admin.catalog.brands.update', $brand) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <input name="name_fa" value="{{ $brand->name_fa }}" aria-label="نام فارسی" required maxlength="160" class="dk-input min-h-9 w-36 text-xs">
                            <input name="name_en" value="{{ $brand->name_en }}" aria-label="نام لاتین" maxlength="160" dir="ltr" class="dk-input numeric-ltr min-h-9 w-32 text-xs">
                            <label class="inline-flex items-center gap-1.5 text-xs font-medium text-neutral-700">
                                <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-brand-600" @checked($brand->is_active)>
                                <span>فعال</span>
                            </label>
                            <x-ui.button type="submit" variant="primary" size="sm">ذخیره</x-ui.button>
                        </form>
                    </td>
                    <td><span class="numeric-ltr text-xs text-neutral-600">{{ $brand->slug }}</span></td>
                    <td class="dk-num">{{ \App\Shared\PersianFormat::number((int) $brand->products_count) }}</td>
                    <td><x-ui.badge :status="$brand->is_active ? 'active' : 'inactive'" /></td>
                    <td>
                        <form method="post" action="{{ route('admin.catalog.brands.destroy', $brand) }}" class="m-0">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="danger" size="sm">حذف</x-ui.button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-neutral-600">برندی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </x-ui.table>
    </div>
</x-layouts.panel>
