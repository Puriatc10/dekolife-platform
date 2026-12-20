<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Notifications\Contracts\SmsDriver;
use App\Modules\Notifications\Infrastructure\FakeSmsDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function authLoginCode(FakeSmsDriver $sms, string $mobile): string
{
    $message = $sms->lastMessageTo($mobile);

    expect($message)->not->toBeNull("هیچ پیامکی برای {$mobile} ارسال نشد.");
    preg_match('/(\d{6})/u', (string) $message, $matches);

    expect($matches[1] ?? null)->not->toBeNull('کد شش‌رقمی در متن پیامک پیدا نشد.');

    return $matches[1];
}

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('shows the forgot-password and mobile OTP login links on the login page', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertSee(route('password.request'))
        ->assertSee(route('login.otp'))
        ->assertSee('ایمیل یا شمارهٔ موبایل');
});

it('accepts a registered mobile number as well as an email with a password', function (): void {
    /** @var User $user */
    $user = User::factory()->create([
        'email' => 'mobile-login@dekolife.test',
        'mobile' => '09121110051',
        'password' => 'password',
        'must_change_password' => false,
    ]);
    $user->assignRole(RoleCode::Store);

    $this->post('/login', ['email' => '09121110051', 'password' => 'password'])
        ->assertRedirect(route('panel.redirect'));
    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post('/login', ['mobile' => '۰۹۱۲۱۱۱۰۰۵۱', 'password' => 'password'])
        ->assertRedirect(route('panel.redirect'));
    $this->assertAuthenticatedAs($user);
});

it('logs in a mobile-only account registered by OTP with a code, and refuses its unknown password generically', function (): void {
    $sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $sms);

    $mobile = '09121110101';

    $this->post('/register', ['mobile' => $mobile])->assertRedirect(route('register.verify'));
    $registerCode = authLoginCode($sms, $mobile);

    $this->post('/register/verify', ['code' => $registerCode, 'name' => 'مشتری موبایل'])
        ->assertRedirect(route('panel.consumer'));

    /** @var User $user */
    $user = User::query()->where('mobile', $mobile)->firstOrFail();

    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();

    // The random password nobody knows cannot sign in, and the answer is the generic one.
    $this->post('/login', ['email' => $mobile, 'password' => 'anything'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post('/login/otp', ['mobile' => $mobile])
        ->assertRedirect(route('login.otp.verify'))
        ->assertSessionHas('status');

    $loginCode = authLoginCode($sms, $mobile);

    $this->post('/login/otp/verify', ['code' => $loginCode])
        ->assertRedirect(route('panel.redirect'));

    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('adm_audit_logs', [
        'event' => 'identity.login',
        'actor_id' => $user->id,
    ]);
});

it('answers an unknown OTP login number the same way, sends nothing and rejects a wrong code generically', function (): void {
    $sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $sms);

    $response = $this->post('/login/otp', ['mobile' => '09129999988'])
        ->assertRedirect(route('login.otp.verify'));

    expect($response->getSession()->get('status'))
        ->toBe('اگر این شماره ثبت شده باشد، کد ورود برای آن پیامک شد.')
        ->and($sms->messages())->toBeEmpty();

    $this->post('/login/otp/verify', ['code' => '123456'])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('logs a user in, audits it and lands on their panel', function (): void {
    /** @var User $user */
    $user = User::factory()->create([
        'email' => 'store@dekolife.test',
        'password' => 'password',
        'must_change_password' => false,
    ]);
    $user->assignRole(RoleCode::Store);

    $this->post('/login', ['email' => 'store@dekolife.test', 'password' => 'password'])
        ->assertRedirect(route('panel.redirect'));

    $this->assertAuthenticatedAs($user);

    $this->assertDatabaseHas('adm_audit_logs', [
        'event' => 'identity.login',
        'actor_id' => $user->id,
    ]);

    expect($user->fresh()->last_login_ip)->not->toBeNull();
});

it('rejects a wrong password with a generic message and audits the failure', function (): void {
    User::factory()->create(['email' => 'store@dekolife.test', 'password' => 'password']);

    $this->post('/login', ['email' => 'store@dekolife.test', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'identity.login.failed']);
});

it('forces a password change before any panel is reachable', function (): void {
    /** @var User $user */
    $user = User::factory()->create([
        'email' => 'invited@dekolife.test',
        'password' => 'temp-password1',
        'must_change_password' => true,
    ]);
    $user->assignRole(RoleCode::Store);

    $this->post('/login', ['email' => 'invited@dekolife.test', 'password' => 'temp-password1'])
        ->assertRedirect(route('password.change'));

    // Any panel redirects back to the change form while the flag is set.
    $this->get('/store')->assertRedirect(route('password.change'));

    $this->post('/password/change', [
        'current_password' => 'temp-password1',
        'password' => 'new-password1',
        'password_confirmation' => 'new-password1',
    ])->assertRedirect(route('panel.redirect'));

    expect($user->fresh()->must_change_password)->toBeFalse();

    $this->get('/store')->assertOk();
    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'identity.password.changed']);
});

it('refuses a password change with the wrong current password', function (): void {
    /** @var User $user */
    $user = User::factory()->create(['password' => 'temp-password1', 'must_change_password' => true]);

    $this->actingAs($user)
        ->post('/password/change', [
            'current_password' => 'not-it',
            'password' => 'new-password1',
            'password_confirmation' => 'new-password1',
        ])
        ->assertSessionHasErrors('current_password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('rejects a weak new password', function (): void {
    /** @var User $user */
    $user = User::factory()->create(['password' => 'temp-password1', 'must_change_password' => true]);

    $this->actingAs($user)
        ->post('/password/change', [
            'current_password' => 'temp-password1',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertSessionHasErrors('password');
});

it('logs out and audits it', function (): void {
    /** @var User $user */
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));

    $this->assertGuest();
    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'identity.logout']);
});
