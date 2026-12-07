<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Shared\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    /** @var User $admin */
    $admin = User::factory()->create(['email' => 'admin@dekolife.test']);
    $admin->assignRole(RoleCode::Admin);

    $this->admin = $admin;
    $this->secret = Totp::generateSecret();
    $admin->forceFill(['two_factor_secret' => Crypt::encryptString($this->secret)])->save();
});

it('sends an admin without a verified second factor to the challenge', function (): void {
    $this->actingAs($this->admin)
        ->get('/admin')
        ->assertRedirect(route('admin.2fa.show'));
});

it('rejects a wrong code and keeps the session unverified', function (): void {
    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => '000000'])
        ->assertRedirect(route('admin.2fa.show'))
        ->assertSessionHasErrors('code');

    expect(session('admin.2fa_verified'))->not->toBeTrue();

    $this->get('/admin')->assertRedirect(route('admin.2fa.show'));
});

it('accepts a valid code, audits the event and opens the dashboard', function (): void {
    $code = (new Totp($this->secret))->code();

    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => $code])
        ->assertRedirect(route('admin.dashboard'));

    $this->get('/admin')
        ->assertOk()
        ->assertSee('پنل مدیریت');

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'admin.2fa.verified']);
});

it('does not let a non-admin user reach the admin panel even with a valid code', function (): void {
    /** @var User $store */
    $store = User::factory()->create();
    $store->assignRole(RoleCode::Store);

    $this->actingAs($store)->get('/admin')->assertForbidden();
});

it('invalidates the second factor on a fresh login', function (): void {
    // A hijacked session must not inherit a verified second factor: the flag lives in the
    // session, so a new session starts unverified.
    $this->actingAs($this->admin)->post('/admin/2fa', ['code' => (new Totp($this->secret))->code()]);
    expect(session('admin.2fa_verified'))->toBeTrue();

    $this->flushSession();

    $this->get('/admin')->assertRedirect(route('admin.2fa.show'));
});

/** A six-digit code that is not the current one, so the tests never depend on luck. */
function wrongTotpCode(string $secret): string
{
    $valid = (new Totp($secret))->code();

    return $valid === '000000' ? '111111' : '000000';
}

it('throttles the 2fa challenge to five attempts a minute per account and address', function (): void {
    $wrong = wrongTotpCode($this->secret);

    foreach (range(1, 5) as $attempt) {
        $this->actingAs($this->admin)
            ->post('/admin/2fa', ['code' => $wrong])
            ->assertRedirect(route('admin.2fa.show'));
    }

    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => $wrong])
        ->assertStatus(429);

    expect(session('admin.2fa_verified'))->not->toBeTrue();
});

it('locks the challenge after five failures, even once the per-minute throttle has passed', function (): void {
    $wrong = wrongTotpCode($this->secret);

    foreach (range(1, 5) as $attempt) {
        $this->actingAs($this->admin)->post('/admin/2fa', ['code' => $wrong]);
    }

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'admin.2fa.locked']);

    // The route throttle window expires after a minute; the lockout must not.
    $this->travel(61)->seconds();

    // Even the *correct* code is refused while the account is locked.
    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => (new Totp($this->secret))->code()])
        ->assertRedirect(route('admin.2fa.show'))
        ->assertSessionHasErrors('code');

    expect(session('admin.2fa_verified'))->not->toBeTrue();

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'admin.2fa.blocked']);
});

it('forgets the failure counter after a successful challenge', function (): void {
    $wrong = wrongTotpCode($this->secret);

    $this->actingAs($this->admin)->post('/admin/2fa', ['code' => $wrong]);
    $this->actingAs($this->admin)->post('/admin/2fa', ['code' => $wrong]);

    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => (new Totp($this->secret))->code()])
        ->assertRedirect(route('admin.dashboard'));

    $this->flushSession();
    $this->travel(61)->seconds();

    // Four more failures must not reach the lock threshold: the counter started again at zero.
    foreach (range(1, 4) as $attempt) {
        $this->actingAs($this->admin)
            ->post('/admin/2fa', ['code' => $wrong])
            ->assertRedirect(route('admin.2fa.show'));
    }

    expect(RateLimiter::attempts('admin-2fa-lock|'.$this->admin->id.'|127.0.0.1'))->toBe(4);
    $this->assertDatabaseMissing('adm_audit_logs', ['event' => 'admin.2fa.locked']);
});

it('accepts a code once and refuses to reuse it', function (): void {
    $now = now()->getTimestamp();
    $code = (new Totp($this->secret))->code($now);
    $expectedStep = intdiv($now, 30);

    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => $code])
        ->assertRedirect(route('admin.dashboard'));

    expect($this->admin->fresh()->two_factor_last_used_step)->toBe($expectedStep);

    // A fresh session, the same 30-second code: this is the shoulder-surf replay.
    $this->flushSession();

    $this->actingAs($this->admin->fresh())
        ->post('/admin/2fa', ['code' => $code])
        ->assertRedirect(route('admin.2fa.show'))
        ->assertSessionHasErrors('code');

    expect(session('admin.2fa_verified'))->not->toBeTrue();

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'admin.2fa.replayed']);
});

it('accepts the next time-step code after the previous one was used', function (): void {
    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => (new Totp($this->secret))->code(now()->getTimestamp())])
        ->assertRedirect(route('admin.dashboard'));

    $this->flushSession();
    $this->travel(31)->seconds();

    $this->actingAs($this->admin->fresh())
        ->post('/admin/2fa', ['code' => (new Totp($this->secret))->code(now()->getTimestamp())])
        ->assertRedirect(route('admin.dashboard'));
});

it('shows the enrolment secret only until the first code confirms it', function (): void {
    $this->actingAs($this->admin)
        ->get('/admin/2fa')
        ->assertOk()
        ->assertSee($this->secret);

    $this->actingAs($this->admin)
        ->post('/admin/2fa', ['code' => (new Totp($this->secret))->code(now()->getTimestamp())])
        ->assertRedirect(route('admin.dashboard'));

    $this->flushSession();

    $this->actingAs($this->admin->fresh())
        ->get('/admin/2fa')
        ->assertOk()
        ->assertDontSee($this->secret)
        ->assertDontSee('otpauth://');
});
