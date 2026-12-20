<x-layouts.storefront title="مقایسهٔ محصولات">
    <div class="space-y-5">
        <div class="dk-card flex flex-wrap items-center justify-between gap-3 p-4 md:p-5">
            <div>
                <h1 class="m-0 text-xl font-extrabold text-neutral-900">مقایسهٔ محصولات</h1>
                <p class="m-0 mt-0.5 text-xs text-neutral-600 tabular-nums">
                    {{ \App\Shared\PersianFormat::number(count($products)) }} از حداکثر {{ \App\Shared\PersianFormat::number(5) }} کالا
                </p>
            </div>
            <x-ui.button :href="route('catalog.index')" variant="secondary" size="sm" icon="plus">
                افزودن کالا از فروشگاه
            </x-ui.button>
        </div>

        @if ($products->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="scale"
                    title="هنوز کالایی برای مقایسه انتخاب نشده است"
                    description="از صفحهٔ محصول یا فهرست فروشگاه، «افزودن به مقایسه» را بزنید."
                >
                    <x-ui.button :href="route('catalog.index')" variant="primary">رفتن به فروشگاه</x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <x-ui.table caption="جدول مقایسه ویژگی‌های مشترک محصولات">
                <thead>
                <tr>
                    <th class="min-w-[140px]">ویژگی</th>
                    @foreach ($products as $product)
                        @php($price = $prices[$product->id] ?? null)
                        <th class="min-w-[180px] align-top">
                            <a href="{{ route('catalog.product', $product->slug) }}" class="text-sm font-bold text-neutral-900 no-underline hover:text-brand-700">
                                {{ $product->name }}
                            </a>
                            <div class="mt-0.5 text-xs font-normal text-neutral-600">{{ $product->brand?->name_fa ?? 'بدون برند' }}</div>
                            <div class="mt-2">
                                @if ($price === null)
                                    <span class="text-xs font-normal text-neutral-600">قیمت تعیین نشده</span>
                                @else
                                    <x-ui.price :amount="$price->finalAmount" size="sm" />
                                @endif
                            </div>
                            <a
                                href="{{ route('catalog.compare', ['ids' => $products->pluck('id')->diff([$product->id])->values()->all()]) }}"
                                class="mt-2 inline-flex items-center gap-1 text-xs font-medium text-[var(--color-danger-text)] no-underline hover:underline"
                            >
                                <x-ui.icon name="trash" :size="13" />
                                <span>حذف از مقایسه</span>
                            </a>
                        </th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @forelse ($sharedAttributes as $attribute)
                    <tr>
                        <th scope="row" class="bg-neutral-50 font-semibold text-neutral-800">
                            {{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}
                        </th>
                        @foreach ($products as $product)
                            @php($value = $product->attributeValues->firstWhere('attribute_id', $attribute->id))
                            <td>{{ $value?->display() ?: '—' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <th scope="row" class="bg-neutral-50 font-semibold text-neutral-800">ویژگی مشترک</th>
                        <td colspan="{{ $products->count() }}" class="text-neutral-600">این کالاها ویژگی مشترکی برای مقایسه ندارند.</td>
                    </tr>
                @endforelse
                </tbody>
            </x-ui.table>
        @endif
    </div>
</x-layouts.storefront>
