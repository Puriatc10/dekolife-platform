<x-layouts.panel :title="$title" :panel="$panel">
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">{{ $title }}</h1>
                <p class="m-0 mt-1 text-sm text-neutral-600 tabular-nums">
                    مجموع {{ \App\Shared\PersianFormat::number($products->total()) }} محصول
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($panel === 'admin')
                    <x-ui.button :href="route('admin.catalog.products.create')" variant="primary" size="sm" icon="plus">محصول جدید</x-ui.button>
                    <x-ui.button :href="route('admin.catalog.categories.index')" variant="secondary" size="sm" icon="layers">دسته‌بندی‌ها</x-ui.button>
                    <x-ui.button :href="route('admin.catalog.brands.index')" variant="secondary" size="sm" icon="tag">برندها</x-ui.button>
                @else
                    <x-ui.button :href="route('supplier.products.create')" variant="primary" size="sm" icon="plus">محصول جدید</x-ui.button>
                @endif
            </div>
        </div>

        @if ($products->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="package"
                    title="محصولی ثبت نشده است"
                    description="با افزودن اولین محصول و ثبت قیمت و موجودی، کالا در فروشگاه نمایش داده می‌شود."
                >
                    <x-ui.button :href="$panel === 'admin' ? route('admin.catalog.products.create') : route('supplier.products.create')" variant="primary" icon="plus">
                        محصول جدید
                    </x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <x-ui.table caption="فهرست محصولات">
                <thead>
                <tr>
                    <th>محصول</th>
                    <th>SKU</th>
                    <th>دسته‌بندی</th>
                    <th>برند</th>
                    @if ($panel === 'admin')
                        <th>تأمین‌کننده</th>
                    @endif
                    <th>وضعیت</th>
                    <th class="dk-num">قیمت مصرف‌کننده</th>
                    <th class="dk-num">موجودی</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($products as $product)
                    @php($row = $priceRows[$product->id] ?? [])
                    @php($editRoute = $panel === 'admin' ? 'admin.catalog.products.edit' : 'supplier.products.edit')
                    <tr>
                        <td>
                            <a href="{{ route($editRoute, $product) }}" class="font-semibold text-neutral-900 no-underline hover:text-brand-700">{{ $product->name }}</a>
                            <div class="numeric-ltr mt-0.5 block text-xs text-neutral-600">{{ $product->slug }}</div>
                        </td>
                        <td><span class="numeric-ltr text-xs">{{ $product->sku }}</span></td>
                        <td>{{ $product->category?->name_fa ?? '—' }}</td>
                        <td>{{ $product->brand?->name_fa ?? '—' }}</td>
                        @if ($panel === 'admin')
                            <td>{{ $product->supplier?->name ?? '—' }}</td>
                        @endif
                        <td><x-ui.badge :status="$product->status" /></td>
                        <td class="dk-num">
                            @if (isset($row['consumer']['amount']))
                                <x-ui.price :amount="(int) $row['consumer']['amount']" :unit="false" size="sm" />
                                @if (($row['consumer']['discount_percent'] ?? 0) > 0)
                                    <span class="ms-1 text-xs text-accent-700">({{ \App\Shared\PersianFormat::percent((int) $row['consumer']['discount_percent']) }})</span>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        <td class="dk-num">{{ \App\Shared\PersianFormat::number((int) ($stock[$product->id] ?? 0)) }}</td>
                        <td>
                            <div class="flex items-center gap-1.5">
                                <x-ui.button :href="route($editRoute, $product)" variant="secondary" size="sm">ویرایش</x-ui.button>
                                <form method="post" class="m-0"
                                      action="{{ $panel === 'admin' ? route('admin.catalog.products.destroy', $product) : route('supplier.products.destroy', $product) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" variant="danger" size="sm">بایگانی</x-ui.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </x-ui.table>

            <div class="dk-card px-4 pb-4">
                <x-ui.pagination :paginator="$products" item-label="محصول" />
            </div>
        @endif
    </div>
</x-layouts.panel>
