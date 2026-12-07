<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The RFC 6238 time-step of the last accepted TOTP code (پیوست ۱ بند ۷).
 *
 * A six-digit code is valid for the whole 30-second step, so without this column the same
 * code opens a second session for anyone who saw it. Storing the step lets the challenge
 * refuse a code it has already accepted (`verifyStep()` returns the step it matched).
 *
 * Nullable: an admin who enrolled but never signed in has no used step yet, and an account
 * with no TOTP secret has nothing to compare against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('two_factor_last_used_step')
                ->nullable()
                ->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('two_factor_last_used_step');
        });
    }
};
