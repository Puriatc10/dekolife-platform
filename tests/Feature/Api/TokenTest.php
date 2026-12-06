<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Notifications\Contracts\SmsDriver;
use App\Modules\Notifications\Infrastructure\FakeSmsDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * The API is not a second implementation: the same accounts, roles and audit trail, reached
 * with a Sanctum token instead of a session (appendix 1: the mobile app talks to this API).
 */
beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $this->sms);
});

it('issues a token for a mobile and password and returns the caller identity', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121330001',
        'email' => 'store-api@dekolife.test',
        'password' => 'secret-password',
        'must_change_password' => false,
    ]);
    $user->assignRole(RoleCode::Store);

    $response = $this->postJson('/api/v1/auth/token', [
        'mobile' => '09121330001',
        'password' => 'secret-password',
        'device_name' => 'android',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'mobile', 'roles']]);

    $token = $response->json('token');

    expect($token)->toBeString();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.mobile', '09121330001')
        ->assertJsonPath('data.roles.0.code', 'store');

    $this->assertDatabaseHas('personal_access_tokens', ['name' => 'android']);
    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'api.token.issued']);
});

it('rejects a wrong password with a field error, not a 500', function (): void {
    User::factory()->create(['mobile' => '09121330002', 'password' => 'secret-password']);

    $this->postJson('/api/v1/auth/token', [
        'mobile' => '09121330002',
        'password' => 'nope',
    ])->assertStatus(422)->assertJsonValidationErrors('mobile');
});

it('refuses the /me endpoint without a token', function (): void {
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('issues a token from an SMS code', function (): void {
    $user = User::factory()->create(['mobile' => '09121330003', 'must_change_password' => false]);
    $user->assignRole(RoleCode::Consumer);

    $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330003'])->assertOk();

    preg_match('/(\d{6})/u', (string) $this->sms->lastMessageTo('09121330003'), $matches);
    expect($matches[1] ?? null)->not->toBeNull();

    $this->postJson('/api/v1/auth/otp-token', [
        'mobile' => '09121330003',
        'code' => $matches[1],
        'device_name' => 'ios',
    ])->assertCreated()->assertJsonStructure(['token']);
});

it('revokes the token on logout', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121330004',
        'password' => 'secret-password',
        'must_change_password' => false,
    ]);
    $user->assignRole(RoleCode::Consumer);

    $token = $this->postJson('/api/v1/auth/token', [
        'mobile' => '09121330004',
        'password' => 'secret-password',
    ])->json('token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    // Within one test the container survives between requests, so a resolved guard would
    // still hold the deleted token's user; a real request starts with empty guards.
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/me')
        ->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

/*
 * ADR-0009. The admin panel's second factor (پیوست ۱ بند ۷) is session-bound, so a bearer
 * token for an admin account would sidestep it — the token endpoints refuse, loudly.
 */

it('refuses a token for an administrator even with the right password', function (): void {
    $admin = User::factory()->create([
        'mobile' => '09121330010',
        'email' => 'admin-token@dekolife.test',
        'password' => 'secret-password',
        'must_change_password' => false,
    ]);
    $admin->assignRole(RoleCode::Admin);

    $this->postJson('/api/v1/auth/token', [
        'mobile' => '09121330010',
        'password' => 'secret-password',
        'device_name' => 'android',
    ])->assertForbidden()->assertJsonPath('error.code', 'admin_token_forbidden');

    expect($admin->tokens()->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'api.token.denied']);
    $this->assertDatabaseMissing('adm_audit_logs', ['event' => 'api.token.issued']);
});

it('refuses an OTP token for an administrator', function (): void {
    $admin = User::factory()->create([
        'mobile' => '09121330011',
        'email' => 'admin-otp@dekolife.test',
        'must_change_password' => false,
    ]);
    $admin->assignRole(RoleCode::Admin);

    $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330011'])->assertOk();

    preg_match('/(\d{6})/u', (string) $this->sms->lastMessageTo('09121330011'), $matches);

    $this->postJson('/api/v1/auth/otp-token', [
        'mobile' => '09121330011',
        'code' => $matches[1] ?? '',
        'device_name' => 'ios',
    ])->assertForbidden()->assertJsonPath('error.code', 'admin_token_forbidden');

    expect($admin->tokens()->count())->toBe(0);
});

it('refuses a token while the password still has to be changed', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121330012',
        'password' => 'temporary-password',
        'must_change_password' => true,
    ]);
    $user->assignRole(RoleCode::Store);

    $this->postJson('/api/v1/auth/token', [
        'mobile' => '09121330012',
        'password' => 'temporary-password',
    ])->assertForbidden()->assertJsonPath('error.code', 'password_change_required');

    expect($user->tokens()->count())->toBe(0);
});

it('refuses an OTP token while the password still has to be changed', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121330013',
        'must_change_password' => true,
    ]);
    $user->assignRole(RoleCode::Store);

    $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330013'])->assertOk();

    preg_match('/(\d{6})/u', (string) $this->sms->lastMessageTo('09121330013'), $matches);

    $this->postJson('/api/v1/auth/otp-token', [
        'mobile' => '09121330013',
        'code' => $matches[1] ?? '',
    ])->assertForbidden()->assertJsonPath('error.code', 'password_change_required');

    expect($user->tokens()->count())->toBe(0);
});

it('issues a token limited to the minimal ability set', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121330014',
        'password' => 'secret-password',
        'must_change_password' => false,
    ]);
    $user->assignRole(RoleCode::Consumer);

    $this->postJson('/api/v1/auth/token', [
        'mobile' => '09121330014',
        'password' => 'secret-password',
    ])->assertCreated()
        ->assertJsonPath('abilities', ['identity:read']);

    $abilities = DB::table('personal_access_tokens')->value('abilities');

    expect(json_decode((string) $abilities, true))->toBe(['identity:read']);
});

/*
 * Requesting a login code must not answer the question «does this number have an account?».
 * Status, body, headers and the throttle behave the same for both; only the SMS differs, and
 * that is invisible to the caller.
 */

it('answers a code request identically for a registered and an unknown number', function (): void {
    $user = User::factory()->create(['mobile' => '09121330020', 'must_change_password' => false]);
    $user->assignRole(RoleCode::Consumer);

    $registered = $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330020']);
    $unknown = $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330021']);

    $registered->assertOk();
    $unknown->assertOk();

    expect($registered->json())->toBe($unknown->json())
        ->and($registered->headers->get('content-type'))->toBe($unknown->headers->get('content-type'))
        ->and($registered->json())->not->toHaveKey('debug_code');

    // The difference the caller must not see: only the registered number gets a message.
    expect($this->sms->lastMessageTo('09121330020'))->not->toBeNull()
        ->and($this->sms->lastMessageTo('09121330021'))->toBeNull();
});

it('throttles a code request identically for a registered and an unknown number', function (): void {
    $user = User::factory()->create(['mobile' => '09121330022', 'must_change_password' => false]);
    $user->assignRole(RoleCode::Consumer);

    $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330022'])->assertOk();
    $registeredBlocked = $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330022']);
    $registeredBlocked->assertStatus(429);

    $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330023'])->assertOk();
    $unknownBlocked = $this->postJson('/api/v1/auth/otp', ['mobile' => '09121330023']);
    $unknownBlocked->assertStatus(429);

    expect($registeredBlocked->json())->toBe($unknownBlocked->json())
        ->and($registeredBlocked->headers->has('Retry-After'))->toBeTrue()
        ->and($unknownBlocked->headers->has('Retry-After'))->toBeTrue();
});

it('spends comparable time on a registered and an unknown number', function (): void {
    $user = User::factory()->create(['mobile' => '09121330024', 'must_change_password' => false]);
    $user->assignRole(RoleCode::Consumer);

    $timed = function (string $mobile): float {
        $start = microtime(true);

        $this->postJson('/api/v1/auth/otp', ['mobile' => $mobile])->assertOk();

        return microtime(true) - $start;
    };

    $registered = $timed('09121330024');
    $unknown = $timed('09121330025');

    // A smoke check, not a proof: the hashing work dominates and is performed on both paths.
    expect(abs($registered - $unknown))->toBeLessThan(0.25);
});
