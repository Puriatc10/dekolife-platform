@extends('layouts.app')

@section('title', 'لینک و QR معرفی')
@section('heading', 'لینک و QR معرفی من')
@section('width', 'wide')
@section('lead')
    <p class="lead">
        این لینک را برای فروشگاه‌ها بفرستید یا QR آن را چاپ کنید. هر فروشگاهی که از این مسیر ثبت‌نام
        کند به نام شما ثبت می‌شود و تا زمان تأیید ادمین در فهرست پایین دیده می‌شود.
        مبلغ کمیسیون در فاز پرداخت محاسبه می‌شود.
    </p>
    <p style="margin-top:10px;">
        <a href="{{ route('marketer.commissions.index') }}"
           style="display:inline-block;padding:8px 14px;border-radius:8px;background:#2563eb;color:#fff;text-decoration:none;font-size:.85rem;">
            کمیسیون‌های من
        </a>
    </p>
@endsection

@section('content')
    <div class="row" style="align-items:flex-start;">
        <div>
            <label for="ref-link">لینک معرفی</label>
            <input id="ref-link" type="text" readonly value="{{ $link }}" dir="ltr" style="font-family:monospace;">
            <p class="muted" style="margin-top:8px;">
                کد معرف: <strong style="font-family:monospace;letter-spacing:.08em;">{{ $code }}</strong>
            </p>
        </div>
        <div style="max-width:240px;">
            <label>QR همین لینک</label>
            <div class="qr" style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:8px;display:inline-block;">
                {!! $qr !!}
            </div>
        </div>
    </div>

    <h2>فروشگاه‌های ثبت‌شده با معرفی شما</h2>

    @if ($profiles->isEmpty())
        <p class="muted">هنوز فروشگاهی از طریق لینک شما ثبت‌نام نکرده است.</p>
    @else
        <p class="muted" style="margin-bottom:10px;">
            {{ $profiles->count() }} درخواست، {{ $approvedCount }} تأییدشده.
        </p>
        <table>
            <thead>
            <tr><th>#</th><th>کسب‌وکار</th><th>متقاضی</th><th>وضعیت</th><th>کد معرف ثبت‌شده</th><th>تاریخ</th></tr>
            </thead>
            <tbody>
            @foreach ($profiles as $profile)
                <tr>
                    <td>{{ $profile->id }}</td>
                    <td>{{ $profile->business_name }}</td>
                    <td>{{ $profile->user?->name }}</td>
                    <td>
                        <span class="tag {{ $profile->status }}">
                            {{ ['pending' => 'در انتظار تأیید', 'approved' => 'تأییدشده', 'rejected' => 'ردشده'][$profile->status] ?? $profile->status }}
                        </span>
                    </td>
                    <td style="font-family:monospace;">{{ $profile->attribution_code ?? '—' }}</td>
                    <td>{{ $profile->attributed_at?->format('Y-m-d') ?? $profile->created_at?->format('Y-m-d') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
