<x-layouts.storefront :title="$category?->name_fa ?? 'همهٔ محصولات'">
    @php
        $resetUrl = $category ? route('catalog.category', $category->slug) : route('catalog.index');
        $activeFilterCount = count($filters['brands'])
            + ($filters['price_min'] !== null && $filters['price_min'] !== '' ? 1 : 0)
            + ($filters['price_max'] !== null && $filters['price_max'] !== '' ? 1 : 0)
            + ($filters['in_stock'] === true ? 1 : 0)
            + ($filters['discounted'] === true ? 1 : 0)
            + ($filters['rating_min'] !== null && $filters['rating_min'] !== '' ? 1 : 0)
            + count(array_filter($filters['attributes'] ?? []));
    @endphp

    <div class="space-y-4">
        {{-- Breadcrumb --}}
        <nav aria-label="مسیر صفحه" class="flex flex-wrap items-center gap-1.5 text-xs text-neutral-600">
            <a href="{{ route('home') }}" class="text-neutral-600 no-underline hover:text-brand-700">خانه</a>
            <x-ui.icon name="chevron-left" :size="13" />
            <a href="{{ route('catalog.index') }}" class="{{ $category ? 'text-neutral-600 hover:text-brand-700' : 'font-semibold text-neutral-900' }} no-underline">فروشگاه</a>
            @if ($category)
                <x-ui.icon name="chevron-left" :size="13" />
                <span aria-current="page" class="font-semibold text-neutral-900">{{ $category->name_fa }}</span>
            @endif
        </nav>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            {{-- Sidebar: Categories & Filters --}}
            <aside class="space-y-4 lg:col-span-3">
                {{-- Categories (desktop card, compact scroll chips on mobile) --}}
                <div class="dk-card hidden p-4 lg:block">
                    <h2 class="m-0 mb-3 text-sm font-bold text-neutral-900">دسته‌بندی‌ها</h2>
                    <ul class="m-0 list-none space-y-1 p-0 text-sm">
                        <li>
                            <a href="{{ route('catalog.index') }}" class="block rounded-lg px-2.5 py-1.5 no-underline transition {{ $category === null ? 'bg-brand-50 font-bold text-brand-700' : 'text-neutral-700 hover:bg-neutral-50' }}">
                                همهٔ محصولات
                            </a>
                        </li>
                        @foreach ($categories as $root)
                            <li>
                                <a href="{{ route('catalog.category', $root->slug) }}" class="block rounded-lg px-2.5 py-1.5 no-underline transition {{ $category?->id === $root->id ? 'bg-brand-50 font-bold text-brand-700' : 'text-neutral-700 hover:bg-neutral-50' }}">
                                    {{ $root->name_fa }}
                                </a>
                                @if ($root->children->isNotEmpty())
                                    <ul class="m-0 mt-0.5 list-none space-y-0.5 ps-4 p-0 text-xs">
                                        @foreach ($root->children as $child)
                                            <li>
                                                <a href="{{ route('catalog.category', $child->slug) }}" class="block rounded-lg px-2 py-1 no-underline transition {{ $category?->id === $child->id ? 'bg-brand-50 font-bold text-brand-700' : 'text-neutral-600 hover:bg-neutral-50' }}">
                                                    {{ $child->name_fa }}
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- Mobile category pills --}}
                <div class="flex gap-2 overflow-x-auto pb-1 lg:hidden">
                    <a href="{{ route('catalog.index') }}" class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold no-underline {{ $category === null ? 'border-brand-600 bg-brand-600 text-white' : 'border-neutral-300 bg-neutral-0 text-neutral-700' }}">
                        همه
                    </a>
                    @foreach ($categories as $root)
                        <a href="{{ route('catalog.category', $root->slug) }}" class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold no-underline {{ $category?->id === $root->id ? 'border-brand-600 bg-brand-600 text-white' : 'border-neutral-300 bg-neutral-0 text-neutral-700' }}">
                            {{ $root->name_fa }}
                        </a>
                    @endforeach
                </div>

                {{-- Filters (collapsible on mobile, open card on desktop) --}}
                <details class="dk-card group p-4 lg:hidden" @if ($activeFilterCount > 0) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between text-sm font-bold text-neutral-900">
                        <span class="inline-flex items-center gap-2">
                            <x-ui.icon name="filter" :size="16" class="text-brand-600" />
                            <span>فیلترهای جستجو</span>
                            @if ($activeFilterCount > 0)
                                <x-ui.badge tone="brand" :label="\App\Shared\PersianFormat::number($activeFilterCount)" />
                            @endif
                        </span>
                        <x-ui.icon name="chevron-left" :size="16" class="transition group-open:-rotate-90" />
                    </summary>
                    <form method="get" action="{{ $resetUrl }}" class="mt-4 space-y-4">
                        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
                        @if ($filters['q'] !== '')
                            <input type="hidden" name="q" value="{{ $filters['q'] }}">
                        @endif

                        <div>
                            <div class="mb-2 text-xs font-bold text-neutral-800">برند</div>
                            <div class="space-y-1.5">
                                @forelse ($brands as $brand)
                                    <label class="flex cursor-pointer items-center justify-between gap-2 text-sm text-neutral-700">
                                        <span class="inline-flex items-center gap-2">
                                            <input type="checkbox" name="brand[]" value="{{ $brand->slug }}" class="h-4 w-4 rounded border-neutral-400 accent-brand-600" @checked(in_array($brand->slug, $filters['brands'], true))>
                                            <span>{{ $brand->name_fa }}</span>
                                        </span>
                                        <span class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::number((int) ($facets[$brand->slug] ?? 0)) }}</span>
                                    </label>
                                @empty
                                    <p class="m-0 text-xs text-neutral-600">برندی ثبت نشده است.</p>
                                @endforelse
                            </div>
                        </div>

                        <div>
                            <div class="mb-2 text-xs font-bold text-neutral-800">محدودهٔ قیمت (تومان)</div>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="number" name="price_min" min="0" inputmode="numeric" placeholder="از" value="{{ $filters['price_min'] }}" class="dk-input min-h-10 text-sm">
                                <input type="number" name="price_max" min="0" inputmode="numeric" placeholder="تا" value="{{ $filters['price_max'] }}" class="dk-input min-h-10 text-sm">
                            </div>
                        </div>

                        <div class="space-y-2">
                            <label class="flex cursor-pointer items-center gap-2 text-sm text-neutral-700">
                                <input type="checkbox" name="in_stock" value="1" class="h-4 w-4 rounded border-neutral-400 accent-brand-600" @checked($filters['in_stock'] === true)>
                                <span>فقط کالاهای موجود</span>
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 text-sm text-neutral-700">
                                <input type="checkbox" name="discounted" value="1" class="h-4 w-4 rounded border-neutral-400 accent-brand-600" @checked($filters['discounted'] === true)>
                                <span>فقط تخفیف‌دار</span>
                            </label>
                        </div>

                        <div>
                            <label for="m-rating-min" class="mb-1.5 block text-xs font-bold text-neutral-800">حداقل امتیاز</label>
                            <select id="m-rating-min" name="rating_min" class="dk-select min-h-10 text-sm">
                                <option value="">همه</option>
                                @foreach ([4, 3, 2] as $rating)
                                    <option value="{{ $rating }}" @selected((float) $filters['rating_min'] === (float) $rating)>{{ \App\Shared\PersianFormat::number($rating) }} ستاره و بالاتر</option>
                                @endforeach
                            </select>
                        </div>

                        @foreach ($attributes as $attribute)
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-neutral-800">{{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}</label>
                                @if ($attribute->type === 'select')
                                    <select name="attr[{{ $attribute->code }}]" class="dk-select min-h-10 text-sm">
                                        <option value="">همه</option>
                                        @foreach ((array) $attribute->options as $option)
                                            <option value="{{ $option }}" @selected(($filters['attributes'][$attribute->code] ?? null) === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($attribute->type === 'number')
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="number" step="any" name="attr[{{ $attribute->code }}][min]" placeholder="از" value="{{ $filters['attributes'][$attribute->code]['min'] ?? '' }}" class="dk-input min-h-10 text-sm">
                                        <input type="number" step="any" name="attr[{{ $attribute->code }}][max]" placeholder="تا" value="{{ $filters['attributes'][$attribute->code]['max'] ?? '' }}" class="dk-input min-h-10 text-sm">
                                    </div>
                                @elseif ($attribute->type === 'boolean')
                                    <select name="attr[{{ $attribute->code }}]" class="dk-select min-h-10 text-sm">
                                        <option value="">همه</option>
                                        <option value="1">دارد</option>
                                        <option value="0">ندارد</option>
                                    </select>
                                @else
                                    <input type="text" name="attr[{{ $attribute->code }}]" value="{{ $filters['attributes'][$attribute->code] ?? '' }}" class="dk-input min-h-10 text-sm">
                                @endif
                            </div>
                        @endforeach

                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <x-ui.button type="submit" variant="primary" size="sm">اعمال فیلتر</x-ui.button>
                            <x-ui.button :href="$resetUrl" variant="secondary" size="sm">پاک کردن</x-ui.button>
                        </div>
                    </form>
                </details>

                {{-- Desktop always-visible filter rail --}}
                <div class="dk-card hidden p-4 lg:block">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="m-0 inline-flex items-center gap-1.5 text-sm font-bold text-neutral-900">
                            <x-ui.icon name="filter" :size="15" class="text-brand-600" />
                            <span>فیلترها</span>
                        </h2>
                        @if ($activeFilterCount > 0)
                            <a href="{{ $resetUrl }}" class="text-xs font-semibold text-brand-700 no-underline hover:underline">حذف همه</a>
                        @endif
                    </div>

                    <form method="get" action="{{ $resetUrl }}" class="space-y-4">
                        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
                        @if ($filters['q'] !== '')
                            <input type="hidden" name="q" value="{{ $filters['q'] }}">
                        @endif

                        <div>
                            <div class="mb-2 text-xs font-bold text-neutral-800">برند</div>
                            <div class="space-y-1.5">
                                @forelse ($brands as $brand)
                                    <label class="flex cursor-pointer items-center justify-between gap-2 text-sm text-neutral-700">
                                        <span class="inline-flex items-center gap-2">
                                            <input type="checkbox" name="brand[]" value="{{ $brand->slug }}" class="h-4 w-4 rounded border-neutral-400 accent-brand-600" @checked(in_array($brand->slug, $filters['brands'], true))>
                                            <span>{{ $brand->name_fa }}</span>
                                        </span>
                                        <span class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::number((int) ($facets[$brand->slug] ?? 0)) }}</span>
                                    </label>
                                @empty
                                    <p class="m-0 text-xs text-neutral-600">برندی ثبت نشده است.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="border-t border-neutral-200 pt-3">
                            <div class="mb-2 text-xs font-bold text-neutral-800">محدودهٔ قیمت (تومان)</div>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="number" name="price_min" min="0" inputmode="numeric" aria-label="حداقل قیمت" placeholder="از" value="{{ $filters['price_min'] }}" class="dk-input min-h-10 text-sm">
                                <input type="number" name="price_max" min="0" inputmode="numeric" aria-label="حداکثر قیمت" placeholder="تا" value="{{ $filters['price_max'] }}" class="dk-input min-h-10 text-sm">
                            </div>
                        </div>

                        <div class="space-y-2 border-t border-neutral-200 pt-3">
                            <label class="flex cursor-pointer items-center gap-2 text-sm text-neutral-700">
                                <input type="checkbox" name="in_stock" value="1" class="h-4 w-4 rounded border-neutral-400 accent-brand-600" @checked($filters['in_stock'] === true)>
                                <span>فقط کالاهای موجود</span>
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 text-sm text-neutral-700">
                                <input type="checkbox" name="discounted" value="1" class="h-4 w-4 rounded border-neutral-400 accent-brand-600" @checked($filters['discounted'] === true)>
                                <span>فقط تخفیف‌دار</span>
                            </label>
                        </div>

                        <div class="border-t border-neutral-200 pt-3">
                            <label for="d-rating-min" class="mb-1.5 block text-xs font-bold text-neutral-800">حداقل امتیاز</label>
                            <select id="d-rating-min" name="rating_min" class="dk-select min-h-10 text-sm">
                                <option value="">همه</option>
                                @foreach ([4, 3, 2] as $rating)
                                    <option value="{{ $rating }}" @selected((float) $filters['rating_min'] === (float) $rating)>{{ \App\Shared\PersianFormat::number($rating) }} ستاره و بالاتر</option>
                                @endforeach
                            </select>
                        </div>

                        @foreach ($attributes as $attribute)
                            <div class="border-t border-neutral-200 pt-3">
                                <label class="mb-1.5 block text-xs font-bold text-neutral-800">{{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}</label>
                                @if ($attribute->type === 'select')
                                    <select name="attr[{{ $attribute->code }}]" class="dk-select min-h-10 text-sm">
                                        <option value="">همه</option>
                                        @foreach ((array) $attribute->options as $option)
                                            <option value="{{ $option }}" @selected(($filters['attributes'][$attribute->code] ?? null) === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($attribute->type === 'number')
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="number" step="any" name="attr[{{ $attribute->code }}][min]" placeholder="از" value="{{ $filters['attributes'][$attribute->code]['min'] ?? '' }}" class="dk-input min-h-10 text-sm">
                                        <input type="number" step="any" name="attr[{{ $attribute->code }}][max]" placeholder="تا" value="{{ $filters['attributes'][$attribute->code]['max'] ?? '' }}" class="dk-input min-h-10 text-sm">
                                    </div>
                                @elseif ($attribute->type === 'boolean')
                                    <select name="attr[{{ $attribute->code }}]" class="dk-select min-h-10 text-sm">
                                        <option value="">همه</option>
                                        <option value="1">دارد</option>
                                        <option value="0">ندارد</option>
                                    </select>
                                @else
                                    <input type="text" name="attr[{{ $attribute->code }}]" value="{{ $filters['attributes'][$attribute->code] ?? '' }}" class="dk-input min-h-10 text-sm">
                                @endif
                            </div>
                        @endforeach

                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <x-ui.button type="submit" variant="primary" size="sm">اعمال</x-ui.button>
                            <x-ui.button :href="$resetUrl" variant="secondary" size="sm">پاک کردن</x-ui.button>
                        </div>
                    </form>
                </div>
            </aside>

            {{-- Product Listing Column --}}
            <section class="min-w-0 space-y-4 lg:col-span-9">
                <div class="dk-card flex flex-col gap-3 p-4 md:flex-row md:items-center md:justify-between">
                    <div class="min-w-0">
                        <h1 class="m-0 text-lg font-extrabold text-neutral-900 md:text-xl">
                            {{ $category?->name_fa ?? 'همهٔ محصولات' }}
                            @if ($filters['q'] !== '')
                                <span class="text-sm font-medium text-neutral-600">— جستجو برای «{{ $filters['q'] }}»</span>
                            @endif
                        </h1>
                        <p class="m-0 mt-0.5 text-xs text-neutral-600 tabular-nums">
                            {{ \App\Shared\PersianFormat::number($products->total()) }} کالا — قیمت‌ها برای سطح «{{ $level->labelFa() }}»
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5" aria-label="مرتب‌سازی">
                        @foreach (['newest' => 'تازه‌ترین', 'price_asc' => 'ارزان‌ترین', 'price_desc' => 'گران‌ترین', 'rating' => 'بیشترین امتیاز', 'popular' => 'محبوب‌ترین'] as $key => $label)
                            <a
                                href="{{ request()->fullUrlWithQuery(['sort' => $key, 'page' => null]) }}"
                                class="rounded-lg border px-3 py-1.5 text-xs font-semibold no-underline transition {{ $filters['sort'] === $key ? 'border-brand-600 bg-brand-600 text-white' : 'border-neutral-200 bg-neutral-0 text-neutral-700 hover:border-brand-300 hover:text-brand-700' }}"
                                @if ($filters['sort'] === $key) aria-current="true" @endif
                            >
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>

                @if ($compareIds !== [])
                    <x-ui.alert tone="info" icon="scale">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>{{ \App\Shared\PersianFormat::number(count($compareIds)) }} کالا برای مقایسه انتخاب شده است.</span>
                            <x-ui.button :href="route('catalog.compare', ['ids' => $compareIds])" variant="primary" size="sm">مشاهده مقایسه</x-ui.button>
                        </div>
                    </x-ui.alert>
                @endif

                @if ($products->isEmpty())
                    <x-ui.card>
                        <x-ui.empty-state
                            icon="search"
                            title="محصولی با این فیلترها پیدا نشد"
                            description="فیلترها را ساده‌تر کنید یا از دسته‌بندی دیگری شروع کنید."
                        >
                            <x-ui.button :href="$resetUrl" variant="primary">حذف فیلترها</x-ui.button>
                        </x-ui.empty-state>
                    </x-ui.card>
                @else
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 md:gap-4">
                        @foreach ($products as $product)
                            @php
                                $compareUrl = (count($compareIds) < 5 || in_array($product->id, $compareIds, true))
                                    ? route('catalog.compare', ['ids' => array_values(array_unique(array_merge($compareIds, [$product->id])))])
                                    : null;
                            @endphp
                            <x-ui.product-card
                                :product="$product"
                                :price="$prices[$product->id] ?? null"
                                :available="$stock[$product->id] ?? 0"
                                :compare-url="$compareUrl"
                                title-tag="h2"
                            />
                        @endforeach
                    </div>

                    <div class="dk-card px-4 pb-4">
                        <x-ui.pagination :paginator="$products" item-label="کالا" />
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.storefront>
