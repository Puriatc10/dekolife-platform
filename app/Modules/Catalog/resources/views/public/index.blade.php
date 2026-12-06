@extends('catalog::layouts.public')

@section('title', $category?->name_fa ?? 'همهٔ محصولات')

@section('content')
    <div class="layout">
        <aside>
            <div class="card">
                <h3>دسته‌بندی‌ها</h3>
                <ul>
                    <li><a href="{{ route('catalog.index') }}">همهٔ محصولات</a></li>
                    @foreach ($categories as $root)
                        <li>
                            <a href="{{ route('catalog.category', $root->slug) }}">{{ $root->name_fa }}</a>
                            @if ($root->children->isNotEmpty())
                                <ul>
                                    @foreach ($root->children as $child)
                                        <li><a href="{{ route('catalog.category', $child->slug) }}">{{ $child->name_fa }}</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="card filters">
                <h3>فیلترها</h3>
                <form method="get" action="{{ $category ? route('catalog.category', $category->slug) : route('catalog.index') }}">
                    <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
                    @if ($filters['q'] !== '')
                        <input type="hidden" name="q" value="{{ $filters['q'] }}">
                    @endif

                    <label>برند</label>
                    @forelse ($brands as $brand)
                        <div style="font-size:.82rem;margin:4px 0;display:flex;justify-content:space-between;gap:6px">
                            <label style="margin:0;display:flex;gap:6px;align-items:center;color:inherit;font-size:inherit">
                                <input type="checkbox" name="brand[]" value="{{ $brand->slug }}"
                                       @checked(in_array($brand->slug, $filters['brands'], true))>
                                {{ $brand->name_fa }}
                            </label>
                            <span class="muted">{{ $facets[$brand->slug] ?? 0 }}</span>
                        </div>
                    @empty
                        <p class="muted">برندی ثبت نشده است.</p>
                    @endforelse

                    <label>محدودهٔ قیمت (تومان)</label>
                    <div class="row">
                        <input type="number" name="price_min" min="0" placeholder="از" value="{{ $filters['price_min'] }}">
                        <input type="number" name="price_max" min="0" placeholder="تا" value="{{ $filters['price_max'] }}">
                    </div>

                    <label style="display:flex;gap:6px;align-items:center">
                        <input type="checkbox" name="in_stock" value="1" @checked($filters['in_stock'] === true)>
                        فقط کالاهای موجود
                    </label>

                    <label style="display:flex;gap:6px;align-items:center">
                        <input type="checkbox" name="discounted" value="1" @checked($filters['discounted'] === true)>
                        فقط تخفیف‌دار
                    </label>

                    <label>حداقل امتیاز</label>
                    <select name="rating_min">
                        <option value="">همه</option>
                        @foreach ([4, 3, 2] as $rating)
                            <option value="{{ $rating }}" @selected((float) $filters['rating_min'] === (float) $rating)>{{ $rating }} ستاره و بالاتر</option>
                        @endforeach
                    </select>

                    @foreach ($attributes as $attribute)
                        <label>{{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}</label>
                        @if ($attribute->type === 'select')
                            <select name="attr[{{ $attribute->code }}]">
                                <option value="">همه</option>
                                @foreach ((array) $attribute->options as $option)
                                    <option value="{{ $option }}" @selected(($filters['attributes'][$attribute->code] ?? null) === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif ($attribute->type === 'number')
                            <div class="row">
                                <input type="number" step="any" name="attr[{{ $attribute->code }}][min]" placeholder="از"
                                       value="{{ $filters['attributes'][$attribute->code]['min'] ?? '' }}">
                                <input type="number" step="any" name="attr[{{ $attribute->code }}][max]" placeholder="تا"
                                       value="{{ $filters['attributes'][$attribute->code]['max'] ?? '' }}">
                            </div>
                        @elseif ($attribute->type === 'boolean')
                            <select name="attr[{{ $attribute->code }}]">
                                <option value="">همه</option>
                                <option value="1">دارد</option>
                                <option value="0">ندارد</option>
                            </select>
                        @else
                            <input type="text" name="attr[{{ $attribute->code }}]" value="{{ $filters['attributes'][$attribute->code] ?? '' }}">
                        @endif
                    @endforeach

                    <div style="display:flex;gap:8px;margin-top:14px">
                        <button class="button" type="submit">اعمال</button>
                        <a class="button ghost" href="{{ $category ? route('catalog.category', $category->slug) : route('catalog.index') }}">پاک کردن</a>
                    </div>
                </form>
            </div>
        </aside>

        <section>
            <div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                <div>
                    <h1 style="margin:0;font-size:1.05rem">{{ $category?->name_fa ?? 'همهٔ محصولات' }}</h1>
                    <span class="muted">{{ $products->total() }} کالا — قیمت‌ها برای سطح «{{ $level->labelFa() }}»</span>
                </div>
                <div style="display:flex;gap:6px;font-size:.82rem;flex-wrap:wrap">
                    @foreach (['newest' => 'تازه‌ترین', 'price_asc' => 'ارزان‌ترین', 'price_desc' => 'گران‌ترین', 'rating' => 'بیشترین امتیاز', 'popular' => 'محبوب‌ترین'] as $key => $label)
                        <a class="button {{ $filters['sort'] === $key ? '' : 'ghost' }}"
                           href="{{ request()->fullUrlWithQuery(['sort' => $key, 'page' => null]) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>

            @if ($compareIds !== [])
                <div class="card" style="display:flex;justify-content:space-between;align-items:center;font-size:.85rem">
                    <span>{{ count($compareIds) }} کالا برای مقایسه انتخاب شده است.</span>
                    <a class="button" href="{{ route('catalog.compare', ['ids' => $compareIds]) }}">مقایسه</a>
                </div>
            @endif

            @if ($products->isEmpty())
                <div class="card">
                    <p style="margin:0 0 8px">محصولی با این فیلترها پیدا نشد.</p>
                    <p class="muted" style="margin:0">فیلترها را ساده‌تر کنید یا از دسته‌بندی دیگری شروع کنید.</p>
                </div>
            @else
                <div class="grid">
                    @foreach ($products as $product)
                        @php($price = $prices[$product->id] ?? null)
                        @php($available = $stock[$product->id] ?? 0)
                        @php($image = $product->media->firstWhere('type', 'image'))
                        <article class="product">
                            <a class="thumb" href="{{ route('catalog.product', $product->slug) }}"
                               style="{{ $image ? 'background-image:url('.e($image->url).')' : '' }}"></a>
                            <div class="body">
                                <a href="{{ route('catalog.product', $product->slug) }}"><h2>{{ $product->name }}</h2></a>
                                <span class="muted">
                                    {{ $product->brand?->name_fa ?? 'بدون برند' }}
                                    @if ($product->rating_count > 0)
                                        — ★ {{ number_format((float) $product->rating_avg, 1) }}
                                    @endif
                                </span>
                                @if ($price === null)
                                    <span class="muted">قیمت تعیین نشده است.</span>
                                @else
                                    <div>
                                        <span class="price">{{ $price->finalAmount->format() }} تومان</span>
                                        @if ($price->isDiscounted())
                                            <span class="strike">{{ $price->amount->format() }}</span>
                                            <span class="badge sale">{{ $price->discountPercent }}٪</span>
                                        @endif
                                    </div>
                                @endif
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:auto">
                                    <span class="badge {{ $available > 0 ? 'ok' : 'no' }}">{{ $available > 0 ? 'موجود' : 'ناموجود' }}</span>
                                    @if (count($compareIds) < 5 || in_array($product->id, $compareIds, true))
                                        <a class="muted" href="{{ route('catalog.compare', ['ids' => array_values(array_unique(array_merge($compareIds, [$product->id])))]) }}">+ مقایسه</a>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="pagination">
                    @if (! $products->onFirstPage())
                        <a class="button ghost" href="{{ $products->previousPageUrl() }}">قبلی</a>
                    @endif
                    <span class="muted">صفحهٔ {{ $products->currentPage() }} از {{ $products->lastPage() }}</span>
                    @if ($products->hasMorePages())
                        <a class="button ghost" href="{{ $products->nextPageUrl() }}">بعدی</a>
                    @endif
                </div>
            @endif
        </section>
    </div>
@endsection
