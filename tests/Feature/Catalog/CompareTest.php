<?php

declare(strict_types=1);

use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * REQ-CAT-007: up to five products side by side on the attributes they share; a sixth is
 * refused; a product without a shared attribute renders an empty cell, not a shifted row.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->supplier = catalogSupplier('09121230051');
    $this->category = catalogCategory('compare-cat', null, 'مقایسه');
    catalogAttribute($this->category, 'warranty', Attribute::TYPE_NUMBER, ['unit' => 'سال']);

    $this->products = [];

    foreach (range(1, 6) as $index) {
        $this->products[] = catalogProduct(
            $this->supplier,
            ['name' => 'کالای مقایسهٔ '.$index],
            ['consumer' => ['amount' => 100_000 * $index]],
            5,
            $this->category,
            // The sixth product deliberately lacks the shared attribute.
            $index === 6 ? [] : ['warranty' => 2],
        );
    }
});

it('compares five products and refuses a sixth', function (): void {
    $ids = array_map(static fn ($product): int => $product->id, array_slice($this->products, 0, 5));

    $this->get('/compare?ids[]='.implode('&ids[]=', $ids))
        ->assertOk()
        ->assertSee('کالای مقایسهٔ 1')
        ->assertSee('کالای مقایسهٔ 5')
        ->assertDontSee('کالای مقایسهٔ 6');

    $this->get('/compare?ids[]='.implode('&ids[]=', array_map(static fn ($p): int => $p->id, $this->products)))
        ->assertStatus(422);
});

it('aligns only the attributes the compared products share', function (): void {
    $one = $this->products[0];
    $two = $this->products[1];
    $six = $this->products[5];

    $shared = $this->get('/compare?ids[]='.$one->id.'&ids[]='.$two->id)->assertOk();
    $shared->assertSee('ویژگی warranty');

    // The sixth has no value for `warranty`, so it is not a shared row: nothing shifts.
    $this->get('/compare?ids[]='.$one->id.'&ids[]='.$six->id)
        ->assertOk()
        ->assertSee('ویژگی مشترکی برای مقایسه ندارند');
});

it('accepts a comma separated id list and ignores unknown ids', function (): void {
    $one = $this->products[0];
    $two = $this->products[1];

    $this->get('/compare?ids='.$one->id.','.$two->id.',999999')
        ->assertOk()
        ->assertSee('کالای مقایسهٔ 1')
        ->assertSee('کالای مقایسهٔ 2');
});
