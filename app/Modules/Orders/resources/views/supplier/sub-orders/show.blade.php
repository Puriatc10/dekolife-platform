@extends('catalog::layouts.panel')

@section('title', 'جزئیات زیرسفارش')

@section('content')
    @php($labels = [
        'paid' => 'پرداخت‌شده', 'confirmed' => 'تأییدشده', 'shipped' => 'ارسال‌شده',
        'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده',
    ])
    @php($order = $subOrder->order)
    @php($buyer = $order?->buyer)

    <div class="card">
        <h1>زیرسفارش {{ $subOrder->sub_order_number }}</h1>
        <p class="muted" style="margin-top:-6px">
            سفارش: {{ $order?->order_number ?? '—' }}
            — وضعیت: <span class="badge">{{ $labels[$subOrder->status] ?? $subOrder->status }}</span>
            — مبلغ: <strong>{{ number_format((int) $subOrder->total_amount) }}</strong> تومان
        </p>

        <h2>اقلام</h2>
        <table>
            <thead>
            <tr><th>محصول</th><th>تنوع</th><th>SKU</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr>
            </thead>
            <tbody>
            @forelse ($subOrder->items as $item)
                <tr>
                    <td>{{ $item->product_title_snapshot }}</td>
                    <td>{{ $item->variant_title_snapshot ?: '—' }}</td>
                    <td dir="ltr">{{ $item->sku_snapshot }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ number_format((int) $item->resolved_unit_amount) }}</td>
                    <td>{{ number_format((int) $item->line_total_amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">قلمی برای این زیرسفارش ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>اطلاعات تحویل خریدار</h2>
        <p class="muted" style="margin-top:0">
            نام: <strong>{{ $buyer?->name ?? '—' }}</strong>
            — موبایل: <strong dir="ltr">{{ $buyer?->mobile ?? '—' }}</strong>
        </p>
        @php($address = $order?->address_snapshot_json)
        @if (is_array($address) && $address !== [])
            <p class="muted" style="line-height:2;">
                گیرنده: <strong>{{ $address['receiver_name'] ?? '—' }}</strong>
                — موبایل: <strong dir="ltr">{{ $address['receiver_mobile'] ?? '—' }}</strong>
                — استان: {{ $address['province'] ?? '—' }}
                — شهر: {{ $address['city'] ?? '—' }}
                — کد پستی: <span dir="ltr">{{ $address['postal_code'] ?? '—' }}</span>
                <br>نشانی: {{ $address['address'] ?? '—' }}
            </p>
        @else
            <p class="muted">نشانی ثبت‌شده‌ای وجود ندارد.</p>
        @endif
        @if ($subOrder->waybill_number)
            <p class="muted">شمارهٔ بارنامه: <strong dir="ltr">{{ $subOrder->waybill_number }}</strong></p>
        @endif
    </div>

    @if ($subOrder->status === 'paid')
        <div class="card">
            <h2>تأیید سفارش</h2>
            <form method="post" action="{{ route('supplier.sub-orders.confirm', $subOrder) }}">
                @csrf
                <button class="button" type="submit">تأیید</button>
            </form>
        </div>
    @endif

    @if ($subOrder->status === 'confirmed')
        <div class="card">
            <h2>ارسال سفارش</h2>
            <form method="post" action="{{ route('supplier.sub-orders.ship', $subOrder) }}">
                @csrf
                <label for="waybill_number">شمارهٔ بارنامه (الزامی)</label>
                <input id="waybill_number" name="waybill_number" value="{{ old('waybill_number') }}"
                       required maxlength="64" pattern=".*\S.*" title="شمارهٔ بارنامه را وارد کنید">
                <button class="button" type="submit" style="margin-top:12px">ارسال</button>
            </form>
        </div>
    @endif

    <p><a href="{{ route('supplier.sub-orders.index') }}">بازگشت به زیرسفارش‌ها</a></p>
@endsection
