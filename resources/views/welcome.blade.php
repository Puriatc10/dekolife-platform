<x-layouts.storefront
    title="بازار مصالح ساختمانی و دکوراسیون"
    description="خرید مستقیم پارکت، لمینت، کاشی و سرامیک، چسب و ملزومات نصب با قیمت‌گذاری شفاف برای مصرف‌کنندگان و فروشگاه‌های همکار."
>
    <div class="space-y-8 md:space-y-10">
        {{-- Hero Banner Carousel + Side Feature Tiles --}}
        <section aria-label="بنرهای ویژه" class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <div data-hero-carousel class="relative flex flex-col justify-between overflow-hidden rounded-2xl border border-brand-800/20 bg-brand-800 lg:col-span-8">
                {{-- Slide 1 --}}
                <div data-hero-slide class="dk-arch-pattern dk-hero-slide flex flex-1 flex-col justify-between p-6 pb-4 text-white md:min-h-[260px] md:p-10 md:pb-6">
                    <div class="flex max-w-lg flex-col gap-3">
                        <h1 class="m-0 text-2xl font-black leading-snug text-white md:text-4xl">
                            تأمین مستقیم پارکت، کاشی و مصالح دکوراسیون
                        </h1>
                        <p class="m-0 text-sm leading-relaxed text-brand-100 md:text-base">
                            قیمت شفاف بر اساس سطح فعال شما («{{ $level->labelFa() }}»)، موجودی واقعی انبار تأمین‌کنندگان و پیگیری کامل ارسال با شمارهٔ بارنامه.
                        </p>
                    </div>
                    <div class="mt-6 flex flex-wrap items-center gap-2.5">
                        <x-ui.button :href="route('catalog.index')" variant="accent" size="md" icon="grid">
                            مشاهدهٔ همهٔ محصولات
                        </x-ui.button>
                        <x-ui.button :href="route('merchant.profiles.index')" variant="secondary" size="md">
                            ثبت‌نام فروشگاه همکار
                        </x-ui.button>
                    </div>
                </div>

                {{-- Slide 2 --}}
                <div data-hero-slide hidden aria-hidden="true" class="dk-hero-slide flex flex-1 flex-col justify-between bg-accent-900 p-6 pb-4 text-white md:min-h-[260px] md:p-10 md:pb-6">
                    <div class="flex max-w-lg flex-col gap-3">
                        <h2 class="m-0 text-2xl font-black leading-snug text-white md:text-4xl">
                            امتیاز خرید و تخفیف پلکانی فاکتور بعدی
                        </h2>
                        <p class="m-0 text-sm leading-relaxed text-accent-100 md:text-base">
                            با هر سفارش پرداخت‌شده امتیاز دریافت کنید و در خرید بعدی به‌صورت خودکار از تخفیف سطح خود بهره‌مند شوید.
                        </p>
                    </div>
                    <div class="mt-6 flex flex-wrap items-center gap-2.5">
                        <x-ui.button :href="route('catalog.index', ['sort' => 'popular'])" variant="accent" size="md" icon="sparkles">
                            پرفروش‌ترین محصولات
                        </x-ui.button>
                        @guest
                            <x-ui.button :href="route('register')" variant="secondary" size="md">
                                ساخت حساب کاربری
                            </x-ui.button>
                        @endguest
                    </div>
                </div>

                {{-- Carousel controls row (never overlaps buttons on mobile) --}}
                <div class="flex items-center justify-between gap-4 border-t border-white/10 bg-neutral-900/20 px-6 py-3 md:px-10">
                    <div class="flex items-center gap-2" role="tablist" aria-label="انتخاب بنر">
                        <button type="button" data-hero-dot aria-current="true" aria-label="بنر ۱" class="h-2.5 w-6 rounded-full bg-white aria-[current=false]:w-2.5 aria-[current=false]:bg-white/45"></button>
                        <button type="button" data-hero-dot aria-current="false" aria-label="بنر ۲" class="h-2.5 w-2.5 rounded-full bg-white aria-[current=false]:bg-white/45 aria-[current=true]:w-6"></button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" data-hero-prev aria-label="اسلاید قبلی" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25">
                            <x-ui.icon name="chevron-right" :size="18" />
                        </button>
                        <button type="button" data-hero-next aria-label="اسلاید بعدی" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25">
                            <x-ui.icon name="chevron-left" :size="18" />
                        </button>
                    </div>
                </div>
            </div>

            {{-- Right-side promo panels --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-4 lg:grid-cols-1">
                <a href="{{ route('catalog.index', ['discounted' => 1]) }}" class="dk-card flex flex-1 flex-col justify-between bg-accent-50 p-5 no-underline transition hover:border-accent-300 hover:shadow-[var(--shadow-2)]">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <h2 class="m-0 text-lg font-extrabold text-accent-900">تخفیف‌ها و پیشنهاد ویژه</h2>
                            <p class="m-0 text-xs leading-relaxed text-accent-800">کالاهای دارای تخفیف فعال در سطح کاربری شما</p>
                        </div>
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-accent-100 text-accent-800">
                            <x-ui.icon name="badge-percent" :size="22" />
                        </span>
                    </div>
                    <span class="mt-4 inline-flex items-center gap-1 text-sm font-bold text-accent-800">
                        <span>مشاهده تخفیف‌ها</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </span>
                </a>

                <a href="{{ route('catalog.compare') }}" class="dk-card flex flex-1 flex-col justify-between bg-brand-50 p-5 no-underline transition hover:border-brand-300 hover:shadow-[var(--shadow-2)]">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <h2 class="m-0 text-lg font-extrabold text-brand-900">مقایسهٔ فنی تا ۵ کالا</h2>
                            <p class="m-0 text-xs leading-relaxed text-brand-800">مشخصات مشترک، برند و قیمت را کنار هم بررسی کنید</p>
                        </div>
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-800">
                            <x-ui.icon name="scale" :size="22" />
                        </span>
                    </div>
                    <span class="mt-4 inline-flex items-center gap-1 text-sm font-bold text-brand-800">
                        <span>رفتن به مقایسه</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </span>
                </a>
            </div>
        </section>

        {{-- Categories strip --}}
        @if ($categories->isNotEmpty())
            <section aria-labelledby="categories-heading" class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="categories-heading" class="m-0 text-lg font-extrabold text-neutral-900 md:text-xl">دسته‌بندی‌های فروشگاه</h2>
                    <a href="{{ route('catalog.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 no-underline hover:underline">
                        <span>همهٔ کالاها</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </a>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach ($categories as $category)
                        @php
                            $catIcon = match ($category->slug) {
                                'parquet-laminate' => 'layers',
                                'tile-ceramic' => 'grid',
                                'subfloor' => 'package',
                                'adhesive' => 'sparkles',
                                default => 'tag',
                            };
                        @endphp
                        <a href="{{ route('catalog.category', $category->slug) }}" class="dk-card flex flex-col items-center gap-2.5 p-3.5 text-center no-underline transition hover:border-brand-300 hover:shadow-[var(--shadow-2)] sm:flex-row sm:items-center sm:p-4 sm:text-start">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                                <x-ui.icon :name="$catIcon" :size="20" />
                            </span>
                            <div class="min-w-0">
                                <div class="text-sm font-bold leading-snug text-neutral-900">{{ $category->name_fa }}</div>
                                <div class="text-xs text-neutral-600 tabular-nums">{{ \App\Shared\PersianFormat::number((int) $category->products_count) }} کالا</div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Special Offers / Featured Band (flat tonal surface, avoids nested card border) --}}
        @if ($specialOffers->isNotEmpty())
            <section aria-labelledby="offers-heading" class="-mx-4 border-y border-accent-200 bg-accent-50 px-4 py-6 md:-mx-6 md:px-6 lg:-mx-8 lg:px-8">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-accent-100 text-accent-800">
                            <x-ui.icon name="badge-percent" :size="20" />
                        </span>
                        <div>
                            <h2 id="offers-heading" class="m-0 text-lg font-extrabold text-accent-900 md:text-xl">
                                {{ $hasRealDiscounts ? 'پیشنهاد ویژه' : 'منتخب دکولایف' }}
                            </h2>
                            <p class="m-0 text-xs text-accent-800">
                                {{ $hasRealDiscounts ? 'کالاهای تخفیف‌دار فعال در این لحظه' : 'گلچینی از کالاهای آماده ارسال برای سطح «'.$level->labelFa().'»' }}
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('catalog.index', $hasRealDiscounts ? ['discounted' => 1] : ['sort' => 'price_asc']) }}" class="dk-btn dk-btn-accent dk-btn-sm">
                        <span>مشاهده همه</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </a>
                </div>

                <div class="dk-rail">
                    @foreach ($specialOffers as $product)
                        <x-ui.product-card
                            :product="$product"
                            :price="$prices[$product->id] ?? null"
                            :available="$stock[$product->id] ?? 0"
                            :compare-url="route('catalog.compare', ['ids' => [$product->id]])"
                        />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Best Sellers --}}
        @if ($bestSellers->isNotEmpty())
            <section aria-labelledby="bestsellers-heading" class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="bestsellers-heading" class="m-0 text-lg font-extrabold text-neutral-900 md:text-xl">پرفروش‌ترین محصولات</h2>
                    <a href="{{ route('catalog.index', ['sort' => 'popular']) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 no-underline hover:underline">
                        <span>مشاهده همه</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </a>
                </div>

                <div class="dk-rail">
                    @foreach ($bestSellers as $product)
                        <x-ui.product-card
                            :product="$product"
                            :price="$prices[$product->id] ?? null"
                            :available="$stock[$product->id] ?? 0"
                            :compare-url="route('catalog.compare', ['ids' => [$product->id]])"
                        />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Newest Products --}}
        @if ($newestProducts->isNotEmpty())
            <section aria-labelledby="newest-heading" class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="newest-heading" class="m-0 text-lg font-extrabold text-neutral-900 md:text-xl">جدیدترین محصولات</h2>
                    <a href="{{ route('catalog.index', ['sort' => 'newest']) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 no-underline hover:underline">
                        <span>همهٔ تازه‌ها</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </a>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 md:gap-4">
                    @foreach ($newestProducts as $product)
                        <x-ui.product-card
                            :product="$product"
                            :price="$prices[$product->id] ?? null"
                            :available="$stock[$product->id] ?? 0"
                            :compare-url="route('catalog.compare', ['ids' => [$product->id]])"
                        />
                    @endforeach
                </div>
            </section>
        @else
            <x-ui.card>
                <x-ui.empty-state
                    icon="package"
                    title="هنوز کالایی در ویترین ثبت نشده است"
                    description="با افزودن محصولات توسط تأمین‌کنندگان، کالاها در همین صفحه نمایش داده می‌شوند."
                >
                    <x-ui.button :href="route('catalog.index')" variant="primary">رفتن به فروشگاه</x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @endif

        {{-- Value proposition strip (real platform facts, zero fabricated claims) --}}
        <section aria-label="مزیت‌های دکولایف" class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="dk-card flex items-start gap-3.5 p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <x-ui.icon name="shield-check" :size="22" />
                </span>
                <div>
                    <h3 class="m-0 text-sm font-bold text-neutral-900">قیمت‌گذاری شفاف بر اساس سطح</h3>
                    <p class="mt-1 mb-0 text-xs leading-relaxed text-neutral-600">
                        فروشگاه‌های تأییدشده قیمت همکار و خریداران خانگی قیمت مصرف‌کننده را به‌صورت دقیق به تومان می‌بینند.
                    </p>
                </div>
            </div>

            <div class="dk-card flex items-start gap-3.5 p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <x-ui.icon name="truck" :size="22" />
                </span>
                <div>
                    <h3 class="m-0 text-sm font-bold text-neutral-900">ارسال مستقیم با ثبت بارنامه</h3>
                    <p class="mt-1 mb-0 text-xs leading-relaxed text-neutral-600">
                        هر زیرسفارش در پنل تأمین‌کننده تأیید و همراه شمارهٔ بارنامه ارسال می‌شود تا خریدار آن را لحظه‌ای پیگیری کند.
                    </p>
                </div>
            </div>

            <div class="dk-card flex items-start gap-3.5 p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-accent-100 text-accent-800">
                    <x-ui.icon name="award" :size="22" />
                </span>
                <div>
                    <h3 class="m-0 text-sm font-bold text-neutral-900">باشگاه امتیاز و تخفیف پلکانی</h3>
                    <p class="mt-1 mb-0 text-xs leading-relaxed text-neutral-600">
                        پس از هر پرداخت موفق امتیاز خرید ثبت می‌شود و تخفیف فاکتور بعدی در سبد خرید اعمال می‌گردد.
                    </p>
                </div>
            </div>
        </section>
    </div>
</x-layouts.storefront>
