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
            — تأمین‌کننده: {{ $subOrder->seller_name_snapshot }}
            — وضعیت: <span class="badge">{{ $labels[$subOrder->status] ?? $subOrder->status }}</span>
            — مبلغ: <strong>{{ number_format((int) $subOrder->total_amount) }}</strong> تومان
            @if ($subOrder->waybill_number)
                — بارنامه: <strong dir="ltr">{{ $subOrder->waybill_number }}</strong>
            @endif
        </p>

        <p class="muted">
            خریدار: {{ $buyer?->name ?? '—' }}
            — موبایل: <strong dir="ltr">{{ $buyer?->mobile ?? '—' }}</strong>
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
                <tr><td colspan="6" class="muted">قلمی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($subOrder->status === 'paid')
        <div class="card">
            <h2>لغو پرداخت‌شده (مسیر استثنا)</h2>
            <p class="muted" style="margin-top:0">
                با لغو، درخواست بازگشت وجه یک‌بار برای این زیرسفارش ثبت می‌شود و امتیاز و کمیسیون برگشت می‌خورد.
            </p>
            <form method="post" action="{{ route('admin.sub-orders.cancel', $subOrder) }}"
                  onsubmit="return confirm('لغو این زیرسفارش پرداخت‌شده و ثبت بازگشت وجه قطعی است. ادامه می‌دهید؟');">
                @csrf
                <label for="reason">دلیل لغو (الزامی)</label>
                <textarea id="reason" name="reason" required maxlength="400">{{ old('reason') }}</textarea>
                <button class="button danger" type="submit" style="margin-top:12px">لغو و ثبت بازگشت وجه</button>
            </form>
        </div>
    @endif

    <p><a href="{{ route('admin.sub-orders.index') }}">بازگشت به زیرسفارش‌ها</a></p>
@endsection
