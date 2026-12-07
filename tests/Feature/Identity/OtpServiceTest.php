<?php

declare(strict_types=1);

use App\Modules\Identity\Application\OtpService;
use App\Modules\Identity\Domain\Exceptions\OtpException;
use App\Modules\Notifications\Contracts\SmsDriver;
use App\Modules\Notifications\Infrastructure\FakeSmsDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Attempt accounting is the brute-force control for every one-time code. These tests pin the
 * two ways it used to be skippable: a throw that rolled the increment back, and a second
 * verification of an already-used code.
 */

beforeEach(function (): void {
    $this->sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $this->sms);

    $this->otp = app(OtpService::class);

    $this->codeSentTo = function (string $mobile): string {
        preg_match('/(\d{6})/u', (string) $this->sms->lastMessageTo($mobile), $matches);

        return $matches[1];
    };
});

it('records the attempt even though verification throws', function (): void {
    $this->otp->issue('09121110020', 'register');
    $code = ($this->codeSentTo)('09121110020');
    $wrong = $code === '000000' ? '111111' : '000000';

    try {
        $this->otp->verify('09121110020', 'register', $wrong);
        $this->fail('A wrong code was accepted.');
    } catch (OtpException $e) {
        expect($e->reason)->toBe('invalid');
    }

    // The increment happened inside a transaction that did not roll back.
    expect((int) DB::table('iam_otp_codes')->value('attempts'))->toBe(1);
});

it('burns one attempt per wrong verification and kills the code after three', function (): void {
    $this->otp->issue('09121110021', 'register');
    $correct = ($this->codeSentTo)('09121110021');
    $wrong = $correct === '000000' ? '111111' : '000000';

    foreach ([1, 2, 3] as $attempt) {
        expect(fn () => $this->otp->verify('09121110021', 'register', $wrong))
            ->toThrow(OtpException::class);

        expect((int) DB::table('iam_otp_codes')->value('attempts'))->toBe($attempt);
    }

    // Even the correct code is refused now — as "too many attempts", not as a valid code.
    try {
        $this->otp->verify('09121110021', 'register', $correct);
        $this->fail('A spent code was accepted.');
    } catch (OtpException $e) {
        expect($e->reason)->toBe('too_many_attempts');
    }
});

it('consumes a code exactly once', function (): void {
    $this->otp->issue('09121110022', 'register', ['intent' => 'register']);

    // Outside a local debugging session the code is never returned to the caller.
    expect($this->otp->verify('09121110022', 'register', ($this->codeSentTo)('09121110022')))
        ->toBe(['intent' => 'register']);

    // The second submission finds no live code: the row is consumed, not merely checked.
    try {
        $this->otp->verify('09121110022', 'register', ($this->codeSentTo)('09121110022'));
        $this->fail('The code was accepted twice.');
    } catch (OtpException $e) {
        expect($e->reason)->toBe('not_issued');
    }
});
