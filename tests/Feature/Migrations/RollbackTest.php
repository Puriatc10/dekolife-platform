<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/*
 * A down() that cannot run is a migration you cannot undo in an incident, so the whole batch is
 * rolled back and re-applied here. `add_referral_attribution` used to fail with MySQL 1553
 * (it dropped an index the foreign key still needed); this test is what keeps it honest.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

it('rolls back and re-applies every migration', function (): void {
    expect(Schema::hasColumn('users', 'referral_code'))->toBeTrue()
        ->and(Schema::hasColumn('mer_merchant_profiles', 'marketer_id'))->toBeTrue()
        // CACHE_STORE=database, QUEUE_CONNECTION=database and SESSION_DRIVER=database in every
        // environment file: the framework tables those drivers need must exist after migrate.
        ->and(Schema::hasTable('cache'))->toBeTrue()
        ->and(Schema::hasTable('cache_locks'))->toBeTrue()
        ->and(Schema::hasTable('sessions'))->toBeTrue()
        ->and(Schema::hasTable('jobs'))->toBeTrue();

    expect(Artisan::call('migrate:rollback'))->toBe(0);

    expect(Schema::hasColumn('users', 'referral_code'))->toBeFalse()
        ->and(Schema::hasColumn('mer_merchant_profiles', 'marketer_id'))->toBeFalse();

    expect(Artisan::call('migrate'))->toBe(0);

    expect(Schema::hasColumn('users', 'referral_code'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'referred_by_marketer_id'))->toBeTrue()
        ->and(Schema::hasColumn('mer_merchant_profiles', 'marketer_id'))->toBeTrue()
        ->and(Schema::hasColumn('mer_merchant_profiles', 'attribution_code'))->toBeTrue();
});
