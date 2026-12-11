<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Http\Controllers;

use App\Models\User;
use App\Modules\Merchants\Application\MerchantProfileService;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Users\Domain\Exceptions\DuplicateNationalIdException;
use App\Shared\Attribution\MarketerAttribution;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The applicant side of store/supplier onboarding (پیوست ۳ ۳-۱: a store or supplier submits
 * its business profile; approval is the admin's, not the applicant's).
 *
 * A marketer's link/QR lands here too: `?ref=<code>` on the form (or the captured session from
 * `/r/<code>`) becomes the profile's `marketer_id`, so the attribution survives the application
 * without the applicant ever seeing or editing it (پیوست ۵ بند ۱).
 */
final class MerchantProfileController
{
    public function __construct(
        private readonly MerchantProfileService $profiles,
        private readonly MarketerAttribution $attribution,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $this->attribution->remember($request->query('ref'));

        return view('merchants::index', [
            'profiles' => MerchantProfile::query()
                ->where('user_id', $user->getKey())
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $type = $request->query('type') === 'supplier' ? 'supplier' : 'store';

        $this->attribution->remember($request->query('ref'));

        return view('merchants::form', [
            'type' => $type,
            'profile' => MerchantProfile::query()
                ->where('user_id', $request->user()->getKey())
                ->where('type', $type)
                ->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $request->input('type') === 'supplier' ? 'supplier' : 'store';

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'national_id' => ['required', 'string'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'province' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:400'],
            'phone' => ['nullable', 'string', 'max:16'],
            'ref' => ['nullable', 'string', 'max:16'],
        ]);

        /** @var User $user */
        $user = $request->user();

        // The form may carry the code inline (a QR that lands directly on the form); otherwise
        // the session captured from the link and the account's registration-time marketer apply.
        $this->attribution->remember($data['ref'] ?? null);
        $marketer = $this->attribution->current($user);

        unset($data['ref']);

        try {
            $this->profiles->submit($user, $type, $data, $marketer);
        } catch (DuplicateNationalIdException $e) {
            throw ValidationException::withMessages(['national_id' => $e->getMessage()]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['business_name' => $e->getMessage()]);
        }

        $this->attribution->forget();

        return redirect()->route('merchant.profiles.index')
            ->with('status', 'پروفایل ثبت شد و در انتظار تأیید ادمین است.');
    }
}
