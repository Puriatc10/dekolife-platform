<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marketer link/QR attribution (پیوست ۵ بند ۱: «خرید با معرفی بازاریاب»).
 *
 * Two facts are stored, and they are deliberately separate:
 *
 * - `users.referral_code` is the marketer's own public code — the value in the link and the QR.
 * - `users.referred_by_marketer_id` records who brought this account in at registration, so the
 *   attribution survives the OTP steps and a later store application in another session.
 *
 * A store/supplier profile then carries a snapshot (`marketer_id`, `attribution_code`,
 * `attributed_at`) because the commission belongs to the marketer who was active at the
 * registration, not to whoever the marketer's code points at later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('referral_code', 16)->nullable()->unique()->after('mobile');
            $table->foreignId('referred_by_marketer_id')->nullable()->after('referral_code')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('mer_merchant_profiles', function (Blueprint $table): void {
            $table->foreignId('marketer_id')->nullable()->after('user_id')
                ->constrained('users')->nullOnDelete();
            $table->string('attribution_code', 16)->nullable()->after('marketer_id');
            $table->timestamp('attributed_at')->nullable()->after('attribution_code');
            $table->index('marketer_id');
        });
    }

    public function down(): void
    {
        // The FK borrowed `mer_merchant_profiles_marketer_id_index`; dropping that index first
        // fails with MySQL 1553 ("needed in a foreign key constraint"). Drop the constraint
        // with its column instead — MySQL removes the index along with the column.
        Schema::table('mer_merchant_profiles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('marketer_id');
            $table->dropColumn(['attribution_code', 'attributed_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referred_by_marketer_id');
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
