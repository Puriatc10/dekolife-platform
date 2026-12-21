<x-layouts.storefront :title="$product->name">
    @php
        $images = $product->media;
        $firstImage = $product->primaryImage();
        [$mainWidth, $mainHeight] = $firstImage ? $firstImage->dimensions(600) : [600, 600];
        $galleryItems = $images->reject(fn ($media) => $firstImage !== null && $media->id === $firstImage->id)->values();
        $hasDiscount = $price !== null && $price->isDiscounted();
        $canCompare = count($compareIds) < 5 || in_array($product->id, $compareIds, true);
        $compareUrl = route('catalog.compare', ['ids' => array_values(array_unique(array_merge($compareIds, [$product->id])))]);
    @endphp

    <div class="space-y-5">
        {{-- Breadcrumb --}}
        <nav aria-label="مسیر صفحه" class="flex flex-wrap items-center gap-1.5 text-xs text-neutral-600">
            <a href="{{ route('home') }}" class="text-neutral-600 no-underline hover:text-brand-700">خانه</a>
            <x-ui.icon name="chevron-left" :size="13" />
            <a href="{{ route('catalog.index') }}" class="text-neutral-600 no-underline hover:text-brand-700">فروشگاه</a>
            <x-ui.icon name="chevron-left" :size="13" />
            <a href="{{ route('catalog.category', $product->category->slug) }}" class="text-neutral-600 no-underline hover:text-brand-700">{{ $product->category->name_fa }}</a>
            @if ($product->brand)
                <x-ui.icon name="chevron-left" :size="13" />
                <a href="{{ route('catalog.index', ['brand' => [$product->brand->slug]]) }}" class="text-neutral-600 no-underline hover:text-brand-700">{{ $product->brand->name_fa }}</a>
            @endif
            <x-ui.icon name="chevron-left" :size="13" />
            <span aria-current="page" class="truncate font-semibold text-neutral-900">{{ $product->name }}</span>
        </nav>

        {{-- Primary Product Panel --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            {{-- Gallery --}}
            <div class="lg:col-span-5">
                <div class="dk-card overflow-hidden p-3">
                    @if ($firstImage)
                        <div class="aspect-square overflow-hidden rounded-xl bg-neutral-100">
                            <img
                                src="{{ $firstImage->mediumUrl() }}"
                                alt="{{ $firstImage->alt ?? $product->name }}"
                                loading="lazy"
                                decoding="async"
                                width="{{ $mainWidth }}"
                                height="{{ $mainHeight }}"
                                class="h-full w-full object-cover"
                            >
                        </div>
                    @else
                        <div class="flex aspect-square items-center justify-center rounded-xl bg-neutral-100 text-neutral-400">
                            <x-ui.icon name="package" :size="56" />
                        </div>
                    @endif

                    @if ($galleryItems->isNotEmpty())
                        <div class="mt-3 grid grid-cols-3 gap-2">
                            @foreach ($galleryItems as $media)
                                @if ($media->isVideo())
                                    <video controls poster="{{ $media->poster_url }}" preload="none" class="col-span-3 w-full rounded-xl bg-neutral-100">
                                        <source src="{{ $media->url }}">
                                    </video>
                                @else
                                    @php([$thumbWidth, $thumbHeight] = $media->dimensions(320))
                                    <img
                                        src="{{ $media->thumbUrl() }}"
                                        alt="{{ $media->alt ?? $product->name }}"
                                        loading="lazy"
                                        decoding="async"
                                        width="{{ $thumbWidth }}"
                                        height="{{ $thumbHeight }}"
                                        class="aspect-square w-full rounded-lg border border-neutral-200 object-cover"
                                    >
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Product Identity & Summary --}}
            <div class="lg:col-span-4">
                <div class="dk-card flex h-full flex-col gap-3 p-5">
                    <div class="flex flex-wrap items-center gap-2 text-xs text-neutral-600">
                        @if ($product->brand)
                            <a href="{{ route('catalog.index', ['brand' => [$product->brand->slug]]) }}" class="dk-badge dk-badge-neutral no-underline hover:border-brand-300">
                                برند: {{ $product->brand->name_fa }}
                            </a>
                        @endif
                        <span class="text-neutral-600">کد کالا: <span class="numeric-ltr font-semibold text-neutral-800">{{ $product->sku }}</span></span>
                    </div>

                    <h1 class="m-0 text-xl font-extrabold leading-snug text-neutral-900 md:text-2xl">{{ $product->name }}</h1>

                    @if ($product->rating_count > 0)
                        <div class="inline-flex items-center gap-1.5 text-sm font-semibold text-accent-700">
                            <x-ui.icon name="star" :size="16" />
                            <span class="tabular-nums">{{ \App\Shared\PersianFormat::decimal((float) $product->rating_avg) }}</span>
                            <span class="text-xs font-normal text-neutral-600">({{ \App\Shared\PersianFormat::number((int) $product->rating_count) }} نظر)</span>
                        </div>
                    @endif

                    @if ($product->short_description)
                        <p class="m-0 border-t border-neutral-200 pt-3 text-sm leading-relaxed text-neutral-700">
                            {{ $product->short_description }}
                        </p>
                    @endif

                    <div class="flex items-center gap-2 border-t border-neutral-200 pt-3 text-xs text-neutral-600">
                        <x-ui.icon name="store" :size="16" class="text-brand-600" />
                        <span>فروشنده: <strong class="text-neutral-900">{{ $product->supplier?->name ?? '—' }}</strong></span>
                    </div>

                    @if ($attributeValues->isNotEmpty())
                        <div class="border-t border-neutral-200 pt-3">
                            <h2 class="m-0 mb-2 text-xs font-bold text-neutral-800">ویژگی‌های کلیدی</h2>
                            <dl class="m-0 grid grid-cols-2 gap-2 text-xs">
                                @foreach ($attributeValues->take(6) as $value)
                                    <div class="rounded-lg bg-neutral-50 px-2.5 py-2">
                                        <dt class="text-neutral-600">{{ $value->attribute->label_fa }}</dt>
                                        <dd class="m-0 mt-0.5 font-bold text-neutral-900">{{ $value->display() }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Sticky Buy Box --}}
            <aside class="lg:col-span-3">
                <div class="dk-card space-y-4 p-5 lg:sticky lg:top-28">
                    @if ($price === null)
                        <x-ui.alert tone="warning">قیمت این کالا هنوز تعیین نشده است.</x-ui.alert>
                    @else
                        <div class="space-y-1">
                            <div class="flex items-center justify-between gap-2 text-xs text-neutral-600">
                                <span>قیمت سطح «{{ $price->level->labelFa() }}»</span>
                            </div>
                            <x-ui.price
                                :amount="$price->finalAmount"
                                :original-amount="$hasDiscount ? $price->amount : null"
                                :discount-percent="$hasDiscount ? $price->discountPercent : null"
                                size="lg"
                            />
                        </div>
                        @if ($price->fallback)
                            <x-ui.alert tone="info">قیمت اختصاصی این سطح ثبت نشده؛ قیمت پیش‌فرض نمایش داده می‌شود.</x-ui.alert>
                        @endif
                    @endif

                    <div class="border-t border-neutral-200 pt-3">
                        @if ($available > 0)
                            <x-ui.badge status="in_stock" :label="'موجود در انبار: '.\App\Shared\PersianFormat::number($available).' عدد'" />
                        @else
                            <x-ui.badge status="out_of_stock" />
                        @endif
                    </div>

                    @auth
                        @if ($price !== null && $available > 0)
                            <form method="post" action="{{ route('cart.items.store') }}" class="space-y-3">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">

                                <div class="dk-field">
                                    <label for="quantity" class="dk-label">تعداد</label>
                                    <div data-stepper class="inline-flex w-full items-center gap-2">
                                        <button type="button" data-step-inc aria-label="افزایش تعداد" class="dk-btn dk-btn-secondary w-11 px-0">
                                            <x-ui.icon name="plus" :size="16" />
                                        </button>
                                        <input id="quantity" name="quantity" type="number" min="1" max="{{ $available }}" value="1" class="dk-input text-center font-bold tabular-nums">
                                        <button type="button" data-step-dec aria-label="کاهش تعداد" class="dk-btn dk-btn-secondary w-11 px-0">
                                            <x-ui.icon name="minus" :size="16" />
                                        </button>
                                    </div>
                                </div>

                                <x-ui.button type="submit" variant="primary" size="lg" icon="shopping-cart" class="w-full">
                                    افزودن به سبد خرید
                                </x-ui.button>
                            </form>
                            <p class="m-0 text-xs text-neutral-600">
                                قیمت نمایش‌داده‌شده برای سطح فعال شماست
                                (<a href="{{ route('panel.redirect') }}" class="font-semibold text-brand-700">تغییر سطح فعال</a>).
                            </p>
                        @elseif ($price === null)
                            <p class="m-0 text-xs text-neutral-600">قیمتی برای سطح فعال شما ثبت نشده است.</p>
                        @endif
                    @else
                        <x-ui.button :href="route('login')" variant="primary" size="lg" icon="log-in" class="w-full">
                            ورود برای خرید
                        </x-ui.button>
                        <p class="m-0 text-center text-xs text-neutral-600">
                            فروشگاه هستید؟ <a href="{{ route('register') }}" class="font-semibold text-brand-700">ثبت‌نام کنید</a>
                        </p>
                    @endauth

                    <div class="border-t border-neutral-200 pt-3">
                        @if ($canCompare)
                            <x-ui.button :href="$compareUrl" variant="ghost" size="sm" icon="scale" class="w-full">
                                افزودن به مقایسه
                            </x-ui.button>
                        @else
                            <p class="m-0 text-center text-xs text-neutral-600">مقایسه پر است (حداکثر ۵ کالا)؛ یکی را حذف کنید.</p>
                        @endif
                    </div>
                </div>
            </aside>
        </div>

        {{-- Description & Technical Specifications --}}
        @if ($product->description)
            <x-ui.card title="توضیحات محصول">
                <div class="max-w-[var(--measure-prose)] text-sm leading-loose text-neutral-700">
                    {!! nl2br(e($product->description)) !!}
                </div>
            </x-ui.card>
        @endif

        @if ($product->specs->isNotEmpty() || $attributeValues->isNotEmpty())
            <x-ui.card title="مشخصات فنی" padding="none">
                <table class="dk-specs">
                    @foreach ($attributeValues as $value)
                        <tr>
                            <th>{{ $value->attribute->label_fa }}</th>
                            <td>{{ $value->display() }}</td>
                        </tr>
                    @endforeach
                    @foreach ($product->specs as $spec)
                        <tr>
                            <th>{{ $spec->label }}</th>
                            <td>{{ $spec->value }}</td>
                        </tr>
                    @endforeach
                </table>
            </x-ui.card>
        @endif

        {{-- Related Products --}}
        @if ($related->isNotEmpty())
            <section aria-labelledby="related-heading" class="space-y-4 pt-2">
                <h2 id="related-heading" class="m-0 text-lg font-extrabold text-neutral-900">محصولات مرتبط</h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 md:gap-4">
                    @foreach ($related as $item)
                        <x-ui.product-card
                            :product="$item"
                            :price="$relatedPrices[$item->id] ?? null"
                            :compare-url="route('catalog.compare', ['ids' => [$item->id]])"
                        />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.storefront>
