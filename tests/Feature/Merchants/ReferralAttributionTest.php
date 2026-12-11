<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Merchants\Application\MerchantProfileService;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Notifications\Contracts\SmsDriver;
use App\Modules\Notifications\Infrastructure\FakeSmsDriver;
use App\Shared\Attribution\MarketerAttribution;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Week 1 of the MVP scope: «store registration through marketer link/QR preserves attribution»
 * (پیوست ۵ بند ۱). The marketer is resolved server-side from the code, carried through the OTP
 * steps and a later store application, and snapshotted on the profile — never overwritten by a
 * later visit that arrives without the link.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $this->sms);

    /** @var User $marketer */
    $marketer = User::factory()->create(['name' => 'بازاریاب نمونه', 'must_change_password' => false]);
    $marketer->assignRole(RoleCode::Marketer);

    $this->marketer = $marketer;
    $this->code = app(MarketerAttribution::class)->codeFor($marketer);
});

function registerCodeFor(FakeSmsDriver $sms, string $mobile): string
{
    preg_match('/(\d{6})/u', (string) $sms->lastMessageTo($mobile), $matches);

    expect($matches[1] ?? null)->not->toBeNull('کد ثبت‌نام در پیامک پیدا نشد.');

    return $matches[1];
}

it('keeps the marketer through OTP registration and into the store application', function (): void {
    $mobile = '09121330001';

    // The visitor scans the QR / opens the link: the code is resolved and remembered.
    $this->get('/r/'.$this->code)->assertRedirect(route('register'));

    expect(session(MarketerAttribution::SESSION_KEY))->toBe($this->marketer->id);

    $this->post('/register', ['mobile' => $mobile])->assertRedirect(route('register.verify'));

    $this->post('/register/verify', [
        'code' => registerCodeFor($this->sms, $mobile),
        'name' => 'فروشندهٔ معرفی‌شده',
    ])->assertRedirect(route('panel.consumer'));

    $applicant = User::query()->where('mobile', $mobile)->firstOrFail();

    // The attribution is on the account, not only in the session: it survives the registration.
    expect($applicant->referred_by_marketer_id)->toBe($this->marketer->id);

    // Days later, in another browser with no session at all, the same account applies for a store.
    $this->flushSession();
    $this->actingAs($applicant)->withSession(['active_role_code' => RoleCode::Consumer->value]);

    $this->post('/merchant/profiles', [
        'type' => 'store',
        'business_name' => 'فروشگاه از طریق بازاریاب',
        'national_id' => '0499370899',
        'city' => 'تهران',
    ])->assertRedirect(route('merchant.profiles.index'));

    $profile = MerchantProfile::query()->firstOrFail();

    expect($profile->marketer_id)->toBe($this->marketer->id)
        ->and($profile->attribution_code)->toBe($this->code)
        ->and($profile->attributed_at)->not->toBeNull();

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'merchant.profile.submitted']);
});

it('attributes an application submitted straight from a referral query parameter', function (): void {
    $applicant = User::factory()->create(['mobile' => '09121330002', 'must_change_password' => false]);
    $applicant->assignRole(RoleCode::Consumer);

    $this->actingAs($applicant)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->get('/merchant/profiles/new?type=store&ref='.$this->code)
        ->assertOk();

    $this->post('/merchant/profiles', [
        'type' => 'store',
        'business_name' => 'فروشگاه دوم',
        'national_id' => '0499370899',
        'ref' => $this->code,
    ])->assertRedirect(route('merchant.profiles.index'));

    expect(MerchantProfile::query()->firstOrFail()->marketer_id)->toBe($this->marketer->id);
});

it('ignores an unknown code and records no attribution', function (): void {
    $applicant = User::factory()->create(['mobile' => '09121330003', 'must_change_password' => false]);
    $applicant->assignRole(RoleCode::Consumer);

    $this->get('/r/NOSUCHCODE')->assertRedirect(route('register'));

    expect(session(MarketerAttribution::SESSION_KEY))->toBeNull();

    $this->actingAs($applicant)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->post('/merchant/profiles', [
            'type' => 'store',
            'business_name' => 'فروشگاه بدون معرف',
            'national_id' => '0499370899',
        ])->assertRedirect(route('merchant.profiles.index'));

    expect(MerchantProfile::query()->firstOrFail()->marketer_id)->toBeNull();
});

it('keeps the first marketer when a rejected applicant resubmits without the link', function (): void {
    /** @var MerchantProfileService $service */
    $service = app(MerchantProfileService::class);

    $applicant = User::factory()->create(['mobile' => '09121330004', 'must_change_password' => false]);
    $applicant->assignRole(RoleCode::Consumer);

    $admin = User::factory()->create();
    $admin->assignRole(RoleCode::Admin);

    $profile = $service->submit($applicant, 'store', [
        'business_name' => 'فروشگاه سوم',
        'national_id' => '0499370899',
    ], $this->marketer);

    $this->actingAs($admin);
    $service->reject($profile, $admin, 'نشانی ناقص');

    // A second marketer's link is open in the browser, but the profile already has an owner.
    $otherMarketer = User::factory()->create(['must_change_password' => false]);
    $otherMarketer->assignRole(RoleCode::Marketer);

    $this->actingAs($applicant->fresh());
    $resubmitted = $service->submit($applicant->fresh(), 'store', [
        'business_name' => 'فروشگاه سوم',
        'national_id' => '0499370899',
        'address' => 'تهران، خیابان نمونه',
    ], $otherMarketer);

    expect($resubmitted->marketer_id)->toBe($this->marketer->id)
        ->and($resubmitted->attribution_code)->toBe($this->code);
});

it('refuses to attribute a marketer to their own store', function (): void {
    $service = app(MerchantProfileService::class);

    $profile = $service->submit($this->marketer, 'store', [
        'business_name' => 'فروشگاه خود بازاریاب',
        'national_id' => '0499370899',
    ], $this->marketer);

    expect($profile->marketer_id)->toBeNull();
});
