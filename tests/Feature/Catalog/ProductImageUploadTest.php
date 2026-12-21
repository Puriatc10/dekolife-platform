<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Admin\Http\Middleware\EnsureAdminTwoFactor;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductMedia;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Product gallery uploads: real server-side validation, GD re-encoding, ownership, deletion,
 * orphan cleanup and the "uploads never execute" guard.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('public');

    $this->owner = catalogSupplier('09121230101', 'تأمین‌کنندهٔ مالک');
    $this->other = catalogSupplier('09121230102', 'تأمین‌کنندهٔ دیگر');
    $this->category = catalogCategory('gallery-cat', null, 'دستهٔ گالری');
    $this->product = catalogProduct(
        $this->owner,
        ['name' => 'محصول گالری', 'sku' => 'GAL-001', 'slug' => 'gallery-product'],
        ['consumer' => ['amount' => 800_000]],
        5,
        $this->category,
    );

    $admin = User::factory()->create(['email' => 'gallery-admin@dekolife.test', 'must_change_password' => false]);
    $admin->assignRole(RoleCode::Admin);
    $this->admin = $admin;
});

function gallerySupplier(User $user): User
{
    test()->actingAs($user)->withSession(['active_role_code' => RoleCode::Supplier->value]);

    return $user;
}

function galleryAdmin(User $user): User
{
    test()->actingAs($user)->withSession([
        'active_role_code' => RoleCode::Admin->value,
        EnsureAdminTwoFactor::SESSION_KEY => true,
    ]);

    return $user;
}

/** @return array<string, mixed> */
function galleryProductPayload(Product $product, array $extra = []): array
{
    return array_merge([
        'category_id' => $product->category_id,
        'brand_id' => null,
        'sku' => $product->sku,
        'name' => $product->name,
        'status' => Product::STATUS_PUBLISHED,
        'prices' => ['consumer' => ['amount' => 800_000]],
        'stock' => 5,
    ], $extra);
}

it('accepts jpeg, png and webp uploads, re-encodes them and generates thumbnails without metadata', function (): void {
    $marker = 'GPS_SECRET_METADATA_12345';
    $jpegBytes = jpegWithMetadataMarker(imageBytes('jpeg', 1600, 1200), $marker);
    expect($jpegBytes)->toContain($marker);

    gallerySupplier($this->owner);

    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [
            imageUpload($jpegBytes, 'holiday-photo.jpg'),
            pngUpload('logo.png', 1200, 900),
            webpUpload('banner.webp', 1000, 500),
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $media = $this->product->media()->orderBy('id')->get();
    expect($media)->toHaveCount(3);

    $disk = Storage::disk('public');
    $formats = ['jpg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP];

    foreach ($media as $index => $item) {
        expect($item->type)->toBe(ProductMedia::TYPE_IMAGE)
            ->and($item->path)->not->toContain('holiday-photo')
            ->and($item->path)->not->toContain('logo')
            ->and($item->path)->not->toContain('banner')
            ->and($item->width)->toBeInt()->toBeGreaterThan(0)
            ->and($item->height)->toBeInt()->toBeGreaterThan(0);

        foreach ([$item->path, $item->thumb_path, $item->medium_path] as $path) {
            expect($path)->not->toBeNull()
                ->and($disk->exists((string) $path))->toBeTrue();
        }

        $ext = pathinfo((string) $item->path, PATHINFO_EXTENSION);
        expect($ext)->toBe(array_keys($formats)[$index]);

        $fullBytes = (string) $disk->get((string) $item->path);
        $fullInfo = getimagesizefromstring($fullBytes);
        expect($fullInfo)->not->toBeFalse()
            ->and($fullInfo[2])->toBe(array_values($formats)[$index])
            ->and($fullInfo[0])->toBe($item->width)
            ->and($fullInfo[1])->toBe($item->height);

        // Re-encoding: the EXIF/GPS comment is gone from the stored bytes.
        expect($fullBytes)->not->toContain($marker)
            ->and($fullBytes)->not->toContain('Exif');

        // Renditions exist and are bounded.
        $thumbInfo = getimagesizefromstring((string) $disk->get((string) $item->thumb_path));
        $mediumInfo = getimagesizefromstring((string) $disk->get((string) $item->medium_path));
        expect(max($thumbInfo[0], $thumbInfo[1]))->toBeLessThanOrEqual(320)
            ->and(max($mediumInfo[0], $mediumInfo[1]))->toBeLessThanOrEqual(800);
    }

    // The 1600x1200 JPEG became 1600x1200 full, 800x600 medium, 320x240 thumb.
    expect($media[0]->width)->toBe(1600)
        ->and($media[0]->height)->toBe(1200)
        ->and(getimagesizefromstring((string) $disk->get((string) $media[0]->medium_path))[0])->toBe(800)
        ->and(getimagesizefromstring((string) $disk->get((string) $media[0]->thumb_path))[0])->toBe(320);

    expect($media->where('is_cover', true))->toHaveCount(1)
        ->and($media[0]->is_cover)->toBeTrue();
});

it('lets a supplier create a product with several uploaded images from the create form', function (): void {
    gallerySupplier($this->owner);

    $this->post('/supplier/products', galleryProductPayload($this->product, [
        'sku' => 'GAL-NEW-1',
        'slug' => 'gallery-new-1',
        'name' => 'محصول دارای تصویر',
        'images' => [jpegUpload('first.jpg'), pngUpload('second.png')],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $created = Product::query()->where('sku', 'GAL-NEW-1')->firstOrFail();
    expect($created->media()->where('type', ProductMedia::TYPE_IMAGE)->count())->toBe(2)
        ->and(Storage::disk('public')->allFiles('products/'.$created->id))->toHaveCount(6);
});

it('lets an admin manage images on any supplier product', function (): void {
    galleryAdmin($this->admin);

    $this->post('/admin/catalog/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('admin-photo.jpg')],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $media = $this->product->media()->firstOrFail();
    expect(Storage::disk('public')->exists((string) $media->path))->toBeTrue();

    $this->delete('/admin/catalog/products/'.$this->product->id.'/media/'.$media->id)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(ProductMedia::query()->whereKey($media->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists((string) $media->path))->toBeFalse();
});

it('refuses every unsafe or invalid upload and stores nothing', function (): void {
    gallerySupplier($this->owner);

    $oversize = str_pad(imageBytes('jpeg', 32, 32), 5 * 1024 * 1024 + 1, "\0");

    $tempNullName = tempnam(sys_get_temp_dir(), 'nullname');
    file_put_contents($tempNullName, imageBytes('jpeg', 32, 32));

    $cases = [
        'php renamed to jpg' => imageUpload('<?php echo "pwn"; ?>', 'shell.jpg'),
        'svg with script' => imageUpload('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.svg'),
        'svg renamed to jpg' => imageUpload('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.jpg'),
        'polyglot jpeg with php payload' => imageUpload(imageBytes('jpeg').'<?php system("id"); ?>', 'polyglot.jpg'),
        'double extension' => imageUpload(imageBytes('jpeg'), 'evil.php.jpg'),
        'zero byte file' => imageUpload('', 'empty.jpg'),
        'oversize file' => imageUpload($oversize, 'huge.jpg'),
        'huge dimensions (decompression bomb)' => imageUpload(pngHeaderWithDimensions(20000, 20000), 'bomb.png'),
        'huge pixel count bomb' => imageUpload(pngHeaderWithDimensions(6000, 5000), 'bomb2.png'),
        'gif content named jpg' => imageUpload(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 'anim.jpg'),
        'pdf content named png' => imageUpload("%PDF-1.4\n%fake", 'doc.png'),
        'html content named jpg' => imageUpload('<html><body><script>alert(1)</script></body></html>', 'page.jpg'),
        'null byte in filename' => new UploadedFile($tempNullName, "bad\0.jpg", 'image/jpeg', null, true),
    ];

    foreach ($cases as $label => $file) {
        $this->post('/supplier/products/'.$this->product->id.'/media', ['images' => [$file]])
            ->assertSessionHasErrors('images.0');

        expect(ProductMedia::query()->where('product_id', $this->product->id)->count())
            ->toBe(0, "case [$label] must store nothing")
            ->and(Storage::disk('public')->allFiles('products'))->toBe([], "case [$label] must write no file");
    }

    @unlink($tempNullName);
});

it('detects the real image type from content, not the extension or client MIME', function (): void {
    gallerySupplier($this->owner);

    // PNG bytes wearing a .jpg extension are accepted, but stored as PNG.
    $pngBytes = imageBytes('png', 400, 300);
    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [UploadedFile::fake()->createWithContent('wrong-extension.jpg', $pngBytes)],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $media = $this->product->media()->firstOrFail();
    expect(pathinfo((string) $media->path, PATHINFO_EXTENSION))->toBe('png')
        ->and(getimagesizefromstring((string) Storage::disk('public')->get((string) $media->path))[2])->toBe(IMAGETYPE_PNG);
});

it('returns 404 when a supplier touches another supplier product or image', function (): void {
    gallerySupplier($this->owner);
    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('owned.jpg')],
    ])->assertRedirect();

    $media = $this->product->media()->firstOrFail();
    $files = [$media->path, $media->thumb_path, $media->medium_path];

    gallerySupplier($this->other);

    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('intruder.jpg')],
    ])->assertNotFound();

    $this->delete('/supplier/products/'.$this->product->id.'/media/'.$media->id)
        ->assertNotFound();

    $this->post('/supplier/products/'.$this->product->id.'/media/'.$media->id.'/cover')
        ->assertNotFound();

    expect(ProductMedia::query()->where('product_id', $this->product->id)->count())->toBe(1)
        ->and(Storage::disk('public')->exists((string) $media->path))->toBeTrue();

    foreach ($files as $path) {
        expect(Storage::disk('public')->exists((string) $path))->toBeTrue();
    }
});

it('deletes an image row with its files and promotes the next image to cover', function (): void {
    gallerySupplier($this->owner);

    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('one.jpg'), jpegUpload('two.jpg')],
    ])->assertRedirect();

    $first = $this->product->media()->orderBy('id')->firstOrFail();
    $second = $this->product->media()->orderBy('id')->skip(1)->firstOrFail();
    expect($first->is_cover)->toBeTrue();

    $this->delete('/supplier/products/'.$this->product->id.'/media/'.$first->id)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(ProductMedia::query()->whereKey($first->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists((string) $first->path))->toBeFalse()
        ->and(Storage::disk('public')->exists((string) $first->thumb_path))->toBeFalse()
        ->and(Storage::disk('public')->exists((string) $first->medium_path))->toBeFalse()
        ->and($second->fresh()->is_cover)->toBeTrue();
});

it('removes every image file when the product itself is deleted', function (): void {
    gallerySupplier($this->owner);
    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('gone.jpg')],
    ])->assertRedirect();

    $media = $this->product->media()->firstOrFail();
    $paths = [$media->path, $media->thumb_path, $media->medium_path];

    $product = $this->product->fresh();
    $product->delete();

    foreach ($paths as $path) {
        expect(Storage::disk('public')->exists((string) $path))->toBeFalse();
    }
});

it('saves alt text, ordering and the chosen cover through the product form', function (): void {
    gallerySupplier($this->owner);
    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('one.jpg'), jpegUpload('two.jpg')],
    ])->assertRedirect();

    $first = $this->product->media()->orderBy('id')->firstOrFail();
    $second = $this->product->media()->orderBy('id')->skip(1)->firstOrFail();

    $this->patch('/supplier/products/'.$this->product->id, galleryProductPayload($this->product, [
        'existing_images' => [
            $first->id => ['alt' => 'تصویر اول', 'sort_order' => 5],
            $second->id => ['alt' => 'تصویر دوم', 'sort_order' => 1],
        ],
        'cover_media_id' => $second->id,
    ]))->assertRedirect()->assertSessionHasNoErrors();

    expect($first->fresh()->alt)->toBe('تصویر اول')
        ->and($first->fresh()->sort_order)->toBe(5)
        ->and($second->fresh()->alt)->toBe('تصویر دوم')
        ->and($second->fresh()->sort_order)->toBe(1)
        ->and($second->fresh()->is_cover)->toBeTrue()
        ->and($this->product->fresh()->primaryImage()?->id)->toBe($second->id);
});

it('refuses more than ten images per product without writing the overflow', function (): void {
    gallerySupplier($this->owner);

    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => array_map(static fn (int $i): UploadedFile => jpegUpload("img-{$i}.jpg", 64, 64), range(1, 5)),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => array_map(static fn (int $i): UploadedFile => jpegUpload("more-{$i}.jpg", 64, 64), range(1, 6)),
    ])->assertSessionHasErrors('images');

    expect(ProductMedia::query()->where('product_id', $this->product->id)->count())->toBe(5)
        ->and(Storage::disk('public')->allFiles('products/'.$this->product->id))->toHaveCount(15);
});

it('validates video links as https URLs on Aparat or YouTube only', function (): void {
    gallerySupplier($this->owner);

    foreach ([
        'https://www.aparat.com/v/demo123' => true,
        'https://youtu.be/demo123' => true,
        'https://www.youtube.com/watch?v=demo123' => true,
        'http://www.aparat.com/v/demo123' => false,
        'https://vimeo.com/123456' => false,
        'https://aparat.com.evil.test/v/1' => false,
        'javascript:alert(1)' => false,
    ] as $url => $allowed) {
        $response = $this->patch('/supplier/products/'.$this->product->id, galleryProductPayload($this->product, [
            'videos' => [['url' => $url, 'poster_url' => null, 'alt' => 'ویدئو']],
        ]));

        if ($allowed) {
            $response->assertSessionHasNoErrors();
            expect($this->product->media()->where('type', ProductMedia::TYPE_VIDEO)->value('url'))->toBe($url);
        } else {
            $response->assertSessionHasErrors('videos.0.url');
        }
    }
});

it('prunes orphaned upload files while keeping referenced ones and recent files', function (): void {
    gallerySupplier($this->owner);
    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('kept.jpg')],
    ])->assertRedirect();

    $media = $this->product->media()->firstOrFail();
    $disk = Storage::disk('public');

    $oldOrphan = 'products/'.$this->product->id.'/orphan-old.jpg';
    $freshOrphan = 'products/'.$this->product->id.'/orphan-fresh.jpg';
    $disk->put($oldOrphan, 'orphan');
    $disk->put($freshOrphan, 'orphan');
    touch($disk->path($oldOrphan), time() - 7200);

    $this->artisan('catalog:prune-orphan-media', ['--hours' => 1])->assertSuccessful();

    expect($disk->exists($oldOrphan))->toBeFalse()
        ->and($disk->exists($freshOrphan))->toBeTrue()
        ->and($disk->exists((string) $media->path))->toBeTrue()
        ->and($disk->exists((string) $media->thumb_path))->toBeTrue();

    $this->artisan('catalog:prune-orphan-media', ['--hours' => 0])->assertSuccessful();

    expect($disk->exists($freshOrphan))->toBeFalse()
        ->and($disk->exists((string) $media->path))->toBeTrue();
});

it('never serves PHP from the uploads path and rate-limits the upload endpoint', function (): void {
    $nginx = (string) file_get_contents(base_path('docker/nginx/default.conf'));
    expect($nginx)->toContain('location ^~ /storage/')
        ->and($nginx)->toContain('return 404;')
        ->and($nginx)->toContain('php|phtml|phar');

    $entrypoint = (string) file_get_contents(base_path('docker/php/entrypoint.sh'));
    expect($entrypoint)->toContain("-name '*.php'")
        ->and($entrypoint)->toContain('chmod -R a-x+X storage/app/public');

    $dockerfile = (string) file_get_contents(base_path('docker/php/Dockerfile'));
    expect($dockerfile)->toContain('--with-webp');

    $compose = (string) file_get_contents(base_path('compose.yaml'));
    expect($compose)->toContain('uploads-data:/var/www/html/storage/app/public');

    $route = Route::getRoutes()->getByName('supplier.products.media.store');
    expect($route)->not->toBeNull()
        ->and(collect($route->gatherMiddleware()))->toContain('throttle:product-media');

    // Uploaded files are always re-encoded image bytes with an image extension.
    gallerySupplier($this->owner);
    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('shell.php.jpg')],
    ])->assertSessionHasErrors('images.0');

    $this->post('/supplier/products/'.$this->product->id.'/media', [
        'images' => [jpegUpload('safe.jpg')],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $media = $this->product->media()->firstOrFail();
    expect($media->path)->toMatch('/\.(jpg|png|webp)$/');

    foreach (Storage::disk('public')->allFiles('products') as $file) {
        expect($file)->not->toMatch('/\.(php|phtml|phar)$/i');
    }
});

it('limits the upload endpoint to twenty requests per minute per user', function (): void {
    gallerySupplier($this->owner);

    for ($i = 0; $i < 20; $i++) {
        $this->post('/supplier/products/'.$this->product->id.'/media', ['images' => []])
            ->assertStatus(302);
    }

    $this->post('/supplier/products/'.$this->product->id.'/media', ['images' => []])
        ->assertStatus(429);
});
