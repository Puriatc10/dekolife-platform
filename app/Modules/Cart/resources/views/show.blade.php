@extends('layouts.app')

@section('title', 'سبد خرید')
@section('heading', 'سبد خرید')
@section('width', 'wide')
@section('lead')
    <p class="lead">
        قیمت هر قلم برای سطح فعال شما «{{ $quote['buyer_role_code'] }}» محاسبه شده است؛
        مبلغ نهایی هنگام ثبت سفارش دوباره در سرور بررسی می‌شود.
    </p>
    <p class="muted" style="margin-bottom:12px;">
        امتیاز شما: <strong>{{ number_format($pointsBalance) }}</strong>
        — تخفیف فاکتور بعدی:
        <strong>{{ $tierPercent > 0 ? $tierPercent.'٪' : 'ندارد' }}</strong>
    </p>
@endsection

@section('content')
    @if ($quote['lines'] === [])
        <p class="muted">سبد خرید شما خالی است.</p>
        <p><a href="{{ route('catalog.index') }}">رفتن به فروشگاه</a></p>
    @else
        <table>
            <thead>
            <tr><th>محصول</th><th>SKU</th><th>قیمت واحد (تومان)</th><th>تعداد</th><th>جمع خط (تومان)</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($quote['lines'] as $line)
                <tr>
                    <td>
                        {{ $line['product_title'] }}
                        @if ($line['variant_title'])
                            <div class="muted">{{ $line['variant_title'] }}</div>
                        @endif
                        @if ($line['price_missing'])
                            <div class="muted" style="color:#b91c1c;">قیمت این سطح ثبت نشده است.</div>
                        @elseif ($line['is_price_fallback'])
                            <div class="muted">قیمت اختصاصی این سطح ثبت نشده؛ قیمت پیش‌فرض نمایش داده می‌شود.</div>
                        @endif
                    </td>
                    <td dir="ltr">{{ $line['sku'] }}</td>
                    <td>{{ number_format((int) $line['resolved_unit_amount']) }}</td>
                    <td>
                        <form class="inline" method="post" action="{{ route('cart.items.update', $line['cart_item_id']) }}" style="display:flex;gap:6px;align-items:center;">
                            @csrf
                            @method('PATCH')
                            <input name="quantity" type="number" min="0" max="99" value="{{ $line['quantity'] }}" style="width:74px;padding:6px 8px;">
                            <button type="submit" class="secondary" style="margin:0;padding:6px 10px;">به‌روزرسانی</button>
                        </form>
                        <div class="muted">موجودی: {{ $line['available'] ?? 0 }} عدد</div>
                    </td>
                    <td>{{ number_format((int) $line['line_subtotal_amount']) }}</td>
                    <td>
                        <form method="post" action="{{ route('cart.items.destroy', $line['cart_item_id']) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="secondary" style="margin:0;padding:6px 10px;">حذف</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div style="margin-top:16px;text-align:left;">
            <p style="margin:4px 0;">جمع کالاها: <strong>{{ number_format((int) $quote['subtotal_amount']) }}</strong> تومان</p>
            @if ((int) $quote['discount_amount'] > 0)
                <p style="margin:4px 0;">
                    تخفیف سطح امتیاز ({{ intdiv((int) $quote['loyalty_basis_points'], 100) }}٪):
                    <strong>{{ number_format((int) $quote['discount_amount']) }}</strong> تومان
                </p>
            @endif
            <p style="margin:4px 0;font-size:1rem;">
                مبلغ قابل پرداخت: <strong>{{ number_format((int) $quote['total_amount']) }}</strong> تومان
            </p>
        </div>

        <form method="post" action="{{ route('checkout.place') }}" style="margin-top:16px;">
            @csrf
            <input type="hidden" name="quote_hash" value="{{ $quote['quote_hash'] }}">
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

            <h2>نشانی تحویل</h2>
            <div class="row">
                <div>
                    <label for="receiver_name">نام گیرنده</label>
                    <input id="receiver_name" name="receiver_name" value="{{ old('receiver_name') }}" maxlength="160" required>
                </div>
                <div>
                    <label for="receiver_mobile">شماره موبایل گیرنده</label>
                    <input id="receiver_mobile" name="receiver_mobile" inputmode="numeric" value="{{ old('receiver_mobile') }}" maxlength="32" required>
                </div>
            </div>
            <div class="row">
                <div>
                    <label for="province">استان</label>
                    <input id="province" name="province" value="{{ old('province') }}" maxlength="120" required>
                </div>
                <div>
                    <label for="city">شهر</label>
                    <input id="city" name="city" value="{{ old('city') }}" maxlength="120" required>
                </div>
                <div>
                    <label for="postal_code">کد پستی</label>
                    <input id="postal_code" name="postal_code" inputmode="numeric" value="{{ old('postal_code') }}" maxlength="20" required>
                </div>
            </div>
            <label for="address">نشانی (خیابان، پلاک، واحد)</label>
            <input id="address" name="address" value="{{ old('address') }}" maxlength="1000" required>

            <button type="submit">ثبت سفارش و رفتن به پرداخت</button>
        </form>

        <p class="muted" style="margin-top:12px;">
            <a href="{{ route('catalog.index') }}">ادامهٔ خرید</a>
        </p>
    @endif
@endsection
