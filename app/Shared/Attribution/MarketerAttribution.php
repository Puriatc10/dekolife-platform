<?php

declare(strict_types=1);

namespace App\Shared\Attribution;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use Illuminate\Support\Str;

/**
 * Marketer link/QR attribution (پیوست ۵ بند ۱).
 *
 * The link a marketer shares is `/<prefix>/{code}`; the same code is what the QR encodes. Two
 * rules keep the attribution honest:
 *
 * 1. **The code is resolved on the server.** A visitor only ever carries a code string in the
 *    session; `current()` re-reads the account and re-checks that it still holds the marketer
 *    role, so a forged or revoked code cannot attribute anything.
 * 2. **Attribution outlives the session.** Registration writes `users.referred_by_marketer_id`,
 *    so the store application that follows days later in another browser still carries the
 *    marketer. A later visit without the link never clears it.
 */
final class MarketerAttribution
{
    public const SESSION_KEY = 'attribution.marketer_id';

    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 8;

    /** The marketer's own public code, created on first use and never rotated silently. */
    public function codeFor(User $marketer): string
    {
        $code = (string) ($marketer->referral_code ?? '');

        if ($code !== '') {
            return $code;
        }

        do {
            $code = $this->randomCode();
        } while (User::query()->where('referral_code', $code)->exists());

        $marketer->forceFill(['referral_code' => $code])->save();

        return $code;
    }

    /** The shareable link — the same string the QR encodes. */
    public function linkFor(User $marketer): string
    {
        return route('referral.capture', ['code' => $this->codeFor($marketer)]);
    }

    /** Resolve a code to a live marketer account, or null for an unknown/revoked one. */
    public function find(?string $code): ?User
    {
        $normalised = $this->normalise($code);

        if ($normalised === null) {
            return null;
        }

        return User::query()
            ->where('referral_code', $normalised)
            ->where('is_active', true)
            ->whereHas('roles', static fn ($query) => $query->where('code', RoleCode::Marketer->value))
            ->first();
    }

    /** Capture a code from a link, a QR or a `?ref=` on the registration form. */
    public function remember(?string $code): ?User
    {
        $marketer = $this->find($code);

        if ($marketer !== null) {
            session()->put(self::SESSION_KEY, $marketer->getKey());
        }

        return $marketer;
    }

    /**
     * The marketer this applicant is attributed to: the code captured in this session first,
     * then the account's registration-time marketer.
     */
    public function current(?User $applicant = null): ?User
    {
        $id = session()->get(self::SESSION_KEY);

        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $marketer = $this->findById((int) $id);

            if ($marketer !== null) {
                return $marketer;
            }
        }

        $referrer = $applicant?->referred_by_marketer_id;

        return $referrer === null ? null : $this->findById((int) $referrer);
    }

    /** Called once the attribution is stored on a profile; the account keeps it either way. */
    public function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    private function findById(int $id): ?User
    {
        return User::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->whereHas('roles', static fn ($query) => $query->where('code', RoleCode::Marketer->value))
            ->first();
    }

    private function normalise(?string $code): ?string
    {
        $code = Str::upper(trim((string) $code));

        if ($code === '' || strlen($code) > 16 || preg_match('/^[A-Z0-9]{4,16}$/', $code) !== 1) {
            return null;
        }

        return $code;
    }

    private function randomCode(): string
    {
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
