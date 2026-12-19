@extends('catalog::layouts.public')

@section('title', $product->name)

@section('content')
    <p class="muted" style="margin-bottom:10px">
        <a href="{{ route('catalog.category', $product->category->slug) }}">{{ $product->category->name_fa }}</a>
        @if ($product->brand)
            / <a href="{{ route('catalog.index', ['brand' => [$product->brand->slug]]) }}">{{ $product->brand->name_fa }}</a>
        @endif
    </p>

    <div class="layout">
        <aside>
            <div class="card">
                @if ($price === null)
                    <p class="muted" style="margin:0">قیمت این کالا هنوز تعیین نشده است.</p>
                @else
                    <div class="muted">قیمت سطح «{{ $price->level->labelFa() }}»</div>
                    <div style="font-size:1.25rem;font-weight:700;margin:4px 0">
                        {{ $price->finalAmount->format() }} تومان
                    </div>
                    @if ($price->isDiscounted())
                        <div class="muted">قیمت پیش از تخفیف: <span class="strike">{{ $price->amount->format() }}</span> ({{ $price->discountPercent }}٪)</div>
                    @endif
                    @if ($price->fallback)
                        <div class="muted">قیمت اختصاصی این سطح ثبت نشده؛ قیمت پیش‌فرض نمایش داده می‌شود.</div>
                    @endif
                @endif

                <div style="margin-top:12px">
                    <span class="badge {{ $available > 0 ? 'ok' : 'no' }}">
                        {{ $available > 0 ? 'موجود در انبار: '.$available.' عدد' : 'ناموجود' }}
                    </span>
                </div>

                @auth
                    @if ($price !== null && $available > 0)
                        <form method="post" action="{{ route('cart.items.store') }}" style="margin-top:12px;display:flex;gap:8px;align-items:end;flex-wrap:wrap;">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <div>
                                <label for="quantity" style="display:block;font-size:.75rem;color:var(--muted)">تعداد</label>
                                <input id="quantity" name="quantity" type="number" min="1" max="{{ $available }}" value="1" style="width:84px;padding:7px 9px;border:1px solid var(--line);border-radius:8px;">
                            </div>
                            <button class="button" type="submit">افزودن به سبد خرید</button>
                        </form>
                        <p class="muted" style="margin:8px 0 0">
                            قیمت نمایش‌داده‌شده برای سطح فعال شماست
                            (<a href="{{ route('panel.redirect') }}">تغییر سطح فعال</a>).
                        </p>
                    @elseif ($price === null)
                        <p class="muted" style="margin:12px 0 0">قیمتی برای سطح فعال شما ثبت نشده است.</p>
                    @endif
                @else
                    <p style="margin:12px 0 0"><a class="button" href="{{ route('login') }}">ورود برای خرید</a></p>
                @endauth

                @if (count($compareIds) < 5 || in_array($product->id, $compareIds, true))
                    <p style="margin:14px 0 0">
                        <a class="button ghost" href="{{ route('catalog.compare', ['ids' => array_values(array_unique(array_merge($compareIds, [$product->id])))]) }}">
                            افزودن به مقایسه
                        </a>
                    </p>
                @else
                    <p class="muted" style="margin:14px 0 0">مقایسه پر است (حداکثر ۵ کالا)؛ یکی را حذف کنید.</p>
                @endif
            </div>

            @if ($attributeValues->isNotEmpty())
                <div class="card">
                    <h3 style="font-size:.85rem;color:var(--muted);margin:0 0 8px">ویژگی‌ها</h3>
                    <table class="specs">
                        @foreach ($attributeValues as $value)
                            <tr>
                                <th>{{ $value->attribute->label_fa }}</th>
                                <td>{{ $value->display() }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endif
        </aside>

        <section>
            <div class="card">
                <h1 style="font-size:1.15rem;margin:0 0 6px">{{ $product->name }}</h1>
                <p class="muted" style="margin:0 0 12px">کد کالا: {{ $product->sku }} — فروشنده: {{ $product->supplier?->name ?? '—' }}</p>

                <div class="gallery">
                    @forelse ($product->media as $media)
                        @if ($media->isVideo())
                            <video controls poster="{{ $media->poster_url }}" preload="none">
                                <source src="{{ $media->url }}">
                            </video>
                        @else
                            <img src="{{ $media->url }}" alt="{{ $media->alt ?? $product->name }}" loading="lazy">
                        @endif
                    @empty
                        <div style="aspect-ratio:16/9;background:#eef1f5;border-radius:12px"></div>
                    @endforelse
                </div>

                @if ($product->short_description)
                    <p style="margin:14px 0 0">{{ $product->short_description }}</p>
                @endif
            </div>

            @if ($product->description)
                <div class="card">
                    <h2 style="font-size:.95rem;margin:0 0 8px">توضیحات</h2>
                    <div style="font-size:.9rem;line-height:1.9">{!! nl2br(e($product->description)) !!}</div>
                </div>
            @endif

            @if ($product->specs->isNotEmpty())
                <div class="card">
                    <h2 style="font-size:.95rem;margin:0 0 8px">مشخصات فنی</h2>
                    <table class="specs">
                        @foreach ($product->specs as $spec)
                            <tr>
                                <th>{{ $spec->label }}</th>
                                <td>{{ $spec->value }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endif

            @if ($related->isNotEmpty())
                <div class="card">
                    <h2 style="font-size:.95rem;margin:0 0 10px">محصولات مرتبط</h2>
                    <div class="grid">
                        @foreach ($related as $item)
                            @php($itemPrice = $relatedPrices[$item->id] ?? null)
                            <article class="product">
                                <a class="thumb" href="{{ route('catalog.product', $item->slug) }}"
                                   style="{{ ($image = $item->media->firstWhere('type', 'image')) ? 'background-image:url('.e($image->url).')' : '' }}"></a>
                                <div class="body">
                                    <a href="{{ route('catalog.product', $item->slug) }}"><h2>{{ $item->name }}</h2></a>
                                    <span class="muted">{{ $itemPrice ? $itemPrice->finalAmount->format().' تومان' : 'قیمت تعیین نشده' }}</span>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
