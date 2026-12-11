<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Merchants\Application\MerchantProfileService;
use App\Shared\Attribution\MarketerAttribution;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Week 1 of the MVP scope: the marketer's link and QR (پیوست ۵ بند ۱، پیوست ۳ S3). The QR must
 * encode the same link the resolver accepts, and the page is part of the marketer panel only.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    /** @var User $marketer */
    $marketer = User::factory()->create(['name' => 'بازاریاب QR', 'must_change_password' => false]);
    $marketer->assignRole(RoleCode::Marketer);

    $this->marketer = $marketer;
});

it('shows the marketer link and a QR that encodes it', function (): void {
    $link = app(MarketerAttribution::class)->linkFor($this->marketer);

    $response = $this->actingAs($this->marketer)
        ->withSession(['active_role_code' => RoleCode::Marketer->value])
        ->get('/marketer/referral')
        ->assertOk();

    $response->assertSee($link, false)
        ->assertSee('/r/'.$this->marketer->fresh()->referral_code, false)
        // The QR is rendered as SVG by the server, so the panel works without JavaScript.
        ->assertSee('<svg', false);

    expect($link)->toContain('/r/'.$this->marketer->fresh()->referral_code);
});

it('lists the stores that arrived through the marketer', function (): void {
    $applicant = User::factory()->create(['mobile' => '09121330101', 'must_change_password' => false]);
    $applicant->assignRole(RoleCode::Consumer);

    app(MerchantProfileService::class)->submit($applicant, 'store', [
        'business_name' => 'فروشگاه معرفی‌شده',
        'national_id' => '0499370899',
    ], $this->marketer);

    $this->actingAs($this->marketer)
        ->withSession(['active_role_code' => RoleCode::Marketer->value])
        ->get('/marketer/referral')
        ->assertOk()
        ->assertSee('فروشگاه معرفی‌شده')
        ->assertSee($this->marketer->fresh()->referral_code);
});

it('refuses the referral page to a consumer', function (): void {
    $consumer = User::factory()->create(['must_change_password' => false]);
    $consumer->assignRole(RoleCode::Consumer);

    $this->actingAs($consumer)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->get('/marketer/referral')
        ->assertForbidden();
});
