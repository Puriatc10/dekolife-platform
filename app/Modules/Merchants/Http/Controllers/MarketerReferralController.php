<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Http\Controllers;

use App\Models\User;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Shared\Attribution\MarketerAttribution;
use App\Shared\Attribution\ReferralQrCode;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The marketer's own page: the link, the QR of that link, and the stores that arrived through it
 * (پیوست ۵ بند ۱، پیوست ۳ S3). Commission amounts are Phase 4; this page only proves that the
 * attribution is recorded and visible to the marketer who earned it.
 */
final class MarketerReferralController
{
    public function __construct(
        private readonly MarketerAttribution $attribution,
        private readonly ReferralQrCode $qr,
    ) {}

    public function show(Request $request): View
    {
        /** @var User $marketer */
        $marketer = $request->user();

        $link = $this->attribution->linkFor($marketer);

        $profiles = MerchantProfile::query()
            ->where('marketer_id', $marketer->getKey())
            ->with('user')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('merchants::marketer.referral', [
            'marketer' => $marketer,
            'code' => $this->attribution->codeFor($marketer),
            'link' => $link,
            'qr' => $this->qr->svg($link),
            'profiles' => $profiles,
            'approvedCount' => $profiles->where('status', MerchantProfile::STATUS_APPROVED)->count(),
        ]);
    }
}
