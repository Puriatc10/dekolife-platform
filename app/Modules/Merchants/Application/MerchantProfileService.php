<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Application;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Users\Application\NationalIdRegistry;
use App\Modules\Users\Domain\Exceptions\DuplicateNationalIdException;
use App\Modules\Users\Domain\NationalId;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Store/supplier onboarding and review.
 *
 * A profile is created `pending`; only an admin decision grants the role, which is why the
 * role is never assigned by the applicant's own request (NEG-MER-01). Rejection keeps the
 * row so the applicant can see why and resubmit.
 */
final class MerchantProfileService
{
    public function __construct(
        private readonly NationalIdRegistry $nationalIds,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{business_name: string, owner_name?: string, national_id: string, postal_code?: string, province?: string, city?: string, address?: string, phone?: string}  $data
     * @param  User|null  $marketer  the marketer whose link/QR brought the applicant (پیوست ۵ بند ۱)
     *
     * @throws DuplicateNationalIdException
     * @throws DomainException when the type is unknown or an approved profile already exists
     */
    public function submit(User $user, string $type, array $data, ?User $marketer = null): MerchantProfile
    {
        if (! in_array($type, ['store', 'supplier'], true)) {
            throw new DomainException('نوع پروفایل نامعتبر است.');
        }

        $nationalId = NationalId::fromString($data['national_id']);

        if (! $nationalId->isValid()) {
            throw new DomainException('کد ملی وارد‌شده معتبر نیست.');
        }

        // A rejected profile can be resubmitted; an already approved one cannot be duplicated.
        $existing = MerchantProfile::query()
            ->where('user_id', $user->getKey())
            ->where('type', $type)
            ->first();

        if ($existing !== null && $existing->isApproved()) {
            throw new DomainException('پروفایل تأییدشدهٔ این نوع برای شما وجود دارد.');
        }

        return DB::transaction(function () use ($existing, $user, $type, $data, $nationalId, $marketer): MerchantProfile {
            $this->nationalIds->claim($nationalId, $user, 'merchant_profile');

            $attribution = $this->attributionFor($user, $existing, $marketer);

            $attributes = [
                'type' => $type,
                'business_name' => $data['business_name'],
                'owner_name' => $data['owner_name'] ?? $user->name,
                'national_id_hash' => $nationalId->hash(),
                'national_id_encrypted' => $nationalId->encrypted(),
                'postal_code' => $data['postal_code'] ?? null,
                'province' => $data['province'] ?? null,
                'city' => $data['city'] ?? null,
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'status' => MerchantProfile::STATUS_PENDING,
                'review_note' => null,
                'reviewed_by_id' => null,
                'reviewed_at' => null,
            ] + $attribution;

            if ($existing !== null) {
                $existing->update($attributes);
                $profile = $existing;
            } else {
                $profile = MerchantProfile::query()->create($attributes + ['user_id' => $user->getKey()]);
            }

            $changes = ['type' => $type];

            if ($attribution !== []) {
                $changes['marketer_id'] = $attribution['marketer_id'];
                $changes['attribution_code'] = $attribution['attribution_code'];
            }

            $this->audit->log('merchant.profile.submitted', $changes, $profile);

            return $profile;
        });
    }

    /**
     * The referral snapshot written onto a profile: the marketer who brought the account, the
     * code they used, and when. An existing attribution is never overwritten — a resubmission
     * from a browser without the link keeps the marketer who was recorded first — and a marketer
     * cannot attribute their own store.
     *
     * @return array{marketer_id?: int, attribution_code?: string, attributed_at?: Carbon}
     */
    private function attributionFor(User $user, ?MerchantProfile $existing, ?User $marketer): array
    {
        if ($marketer === null || $existing?->marketer_id !== null) {
            return [];
        }

        if ($marketer->getKey() === $user->getKey()) {
            return [];
        }

        return [
            'marketer_id' => (int) $marketer->getKey(),
            'attribution_code' => (string) $marketer->referral_code,
            'attributed_at' => now(),
        ];
    }

    /** Approval grants the role; the audit row records who decided and what changed. */
    public function approve(MerchantProfile $profile, User $admin, ?string $note = null): MerchantProfile
    {
        if (! $profile->isPending()) {
            throw new DomainException('این پروفایل در وضعیت بررسی نیست.');
        }

        return DB::transaction(function () use ($profile, $admin, $note): MerchantProfile {
            // The check above reads a model that another admin may already have decided on.
            // The authoritative check is this one: the row is locked and re-read inside the
            // transaction, so a second approval waits, sees `approved`, and is refused
            // instead of granting the role and writing a second audit row.
            $locked = MerchantProfile::query()->whereKey($profile->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw new DomainException('این پروفایل در وضعیت بررسی نیست.');
            }

            $locked->update([
                'status' => MerchantProfile::STATUS_APPROVED,
                'review_note' => $note,
                'reviewed_by_id' => $admin->getKey(),
                'reviewed_at' => now(),
            ]);

            $role = $locked->type === 'supplier' ? RoleCode::Supplier : RoleCode::Store;

            $locked->user->assignRole($role, $admin);

            $this->audit->log('merchant.profile.approved', ['type' => $locked->type, 'role' => $role->value], $locked);

            return $locked->refresh();
        });
    }

    public function reject(MerchantProfile $profile, User $admin, string $reason): MerchantProfile
    {
        if (! $profile->isPending()) {
            throw new DomainException('این پروفایل در وضعیت بررسی نیست.');
        }

        return DB::transaction(function () use ($profile, $admin, $reason): MerchantProfile {
            // Same re-check under the row lock as approve(): a rejection racing an approval
            // must not overwrite the decision that committed first.
            $locked = MerchantProfile::query()->whereKey($profile->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw new DomainException('این پروفایل در وضعیت بررسی نیست.');
            }

            $locked->update([
                'status' => MerchantProfile::STATUS_REJECTED,
                'review_note' => $reason,
                'reviewed_by_id' => $admin->getKey(),
                'reviewed_at' => now(),
            ]);

            $this->audit->log('merchant.profile.rejected', ['type' => $locked->type, 'reason' => $reason], $locked);

            return $locked->refresh();
        });
    }
}
