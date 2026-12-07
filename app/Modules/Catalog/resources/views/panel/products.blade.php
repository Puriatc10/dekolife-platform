@extends('catalog::layouts.panel')

@section('title', $title)

@section('content')
    <div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <h1 style="margin:0">{{ $title }}</h1>
        @if ($panel === 'admin')
            <div style="display:flex;gap:8px">
                <a class="button ghost" href="{{ route('admin.catalog.products.create') }}">محصول جدید</a>
                <a class="button ghost" href="{{ route('admin.catalog.categories.index') }}">دسته‌بندی‌ها</a>
                <a class="button ghost" href="{{ route('admin.catalog.brands.index') }}">برندها</a>
            </div>
        @else
            <a class="button" href="{{ route('supplier.products.create') }}">محصول جدید</a>
        @endif
    </div>

    <div class="card">
        <table>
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
                <th>قیمت مصرف‌کننده</th>
                <th>موجودی</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($products as $product)
                @php($row = $priceRows[$product->id] ?? [])
                @php($editRoute = $panel === 'admin' ? 'admin.catalog.products.edit' : 'supplier.products.edit')
                <tr>
                    <td>
                        <a href="{{ route($editRoute, $product) }}">{{ $product->name }}</a>
                        <div class="muted">{{ $product->slug }}</div>
                    </td>
                    <td>{{ $product->sku }}</td>
                    <td>{{ $product->category?->name_fa }}</td>
                    <td>{{ $product->brand?->name_fa ?? '—' }}</td>
                    @if ($panel === 'admin')
                        <td>{{ $product->supplier?->name }}</td>
                    @endif
                    <td>
                        <span class="badge {{ $product->status }}">{{ $product->status }}</span>
                    </td>
                    <td>
                        {{ isset($row['consumer']['amount']) ? number_format((int) $row['consumer']['amount']) : '—' }}
                        @if (($row['consumer']['discount_percent'] ?? 0) > 0)
                            <span class="muted">({{ $row['consumer']['discount_percent'] }}٪)</span>
                        @endif
                    </td>
                    <td>{{ $stock[$product->id] ?? 0 }}</td>
                    <td>
                        <div class="actions">
                            <a class="button ghost" href="{{ route($editRoute, $product) }}">ویرایش</a>
                            <form class="inline-form" method="post"
                                  action="{{ $panel === 'admin' ? route('admin.catalog.products.destroy', $product) : route('supplier.products.destroy', $product) }}">
                                @csrf
                                @method('DELETE')
                                <button class="button danger" type="submit">بایگانی</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $panel === 'admin' ? 9 : 8 }}" class="muted">محصولی ثبت نشده است.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        <div class="pagination">
            @if (! $products->onFirstPage())
                <a class="button ghost" href="{{ $products->previousPageUrl() }}">قبلی</a>
            @endif
            <span class="muted">صفحهٔ {{ $products->currentPage() }} از {{ $products->lastPage() }} — {{ $products->total() }} محصول</span>
            @if ($products->hasMorePages())
                <a class="button ghost" href="{{ $products->nextPageUrl() }}">بعدی</a>
            @endif
        </div>
    </div>
@endsection
