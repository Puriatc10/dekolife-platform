@extends('catalog::layouts.public')

@section('title', 'مقایسهٔ محصولات')

@section('content')
    <div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h1 style="margin:0;font-size:1.05rem">مقایسهٔ محصولات</h1>
        <span class="muted">{{ count($products) }} از حداکثر ۵ کالا</span>
    </div>

    @if ($products->isEmpty())
        <div class="card">
            <p style="margin:0 0 8px">هنوز کالایی برای مقایسه انتخاب نشده است.</p>
            <p class="muted" style="margin:0">از صفحهٔ محصول یا فهرست، «افزودن به مقایسه» را بزنید.</p>
        </div>
    @else
        <div style="overflow-x:auto">
            <table class="compare-table">
                <thead>
                <tr>
                    <th style="width:140px">ویژگی</th>
                    @foreach ($products as $product)
                        <th>
                            <a href="{{ route('catalog.product', $product->slug) }}">{{ $product->name }}</a>
                            <div class="muted">{{ $product->brand?->name_fa ?? 'بدون برند' }}</div>
                            <div style="margin-top:6px">
                                @php($price = $prices[$product->id] ?? null)
                                @if ($price === null)
                                    <span class="muted">قیمت تعیین نشده</span>
                                @else
                                    <span class="price">{{ $price->finalAmount->format() }} تومان</span>
                                @endif
                            </div>
                            <a class="muted" style="display:block;margin-top:6px"
                               href="{{ route('catalog.compare', ['ids' => $products->pluck('id')->diff([$product->id])->values()->all()]) }}">
                                حذف از مقایسه
                            </a>
                        </th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($sharedAttributes as $attribute)
                    <tr>
                        <th>{{ $attribute->label_fa }}{{ $attribute->unit ? ' ('.$attribute->unit.')' : '' }}</th>
                        @foreach ($products as $product)
                            @php($value = $product->attributeValues->firstWhere('attribute_id', $attribute->id))
                            <td>{{ $value?->display() ?: '—' }}</td>
                        @endforeach
                    </tr>
                @endforeach

                @if ($sharedAttributes->isEmpty())
                    <tr>
                        <th>ویژگی مشترک</th>
                        <td colspan="{{ $products->count() }}" class="muted">این کالاها ویژگی مشترکی برای مقایسه ندارند.</td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
    @endif
@endsection
