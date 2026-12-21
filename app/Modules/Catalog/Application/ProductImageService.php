<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductMedia;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The only write path for product gallery images.
 *
 * Every rule is enforced here, server-side, and never from the client's filename or MIME:
 *
 *  - the real type comes from `finfo` on the file contents — jpeg, png and webp only; SVG, GIF,
 *    PDF, HTML, PHP and any other content is refused even when named `.jpg`;
 *  - the client filename is only inspected for policy (null bytes, double extensions) and is
 *    never used for storage — stored names are random;
 *  - 0-byte files, files over 5 MB and images with absurd pixel dimensions (decompression
 *    bombs) are refused before GD ever allocates the pixel buffer;
 *  - every accepted image is fully decoded and re-encoded through GD (which also guarantees
 *    GD supports WebP — the image build enables it). Re-encoding drops EXIF/GPS, comments,
 *    trailing data and any embedded payload. PHP/script markers in the bytes are refused.
 *
 * A product has at most MAX_PER_PRODUCT uploaded images. Files live on the `public` disk under
 * `products/{productId}/` (served through the storage link, never executed: see the nginx
 * `/storage/` block and the entrypoint guard).
 */
final class ProductImageService
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_PER_PRODUCT = 10;

    public const MAX_EDGE = 8000;

    public const MAX_PIXELS = 24_000_000;

    private const FULL_EDGE = 2000;

    private const MEDIUM_EDGE = 800;

    private const THUMB_EDGE = 320;

    /** @var array<string, array{ext: string, type: int}> */
    private const ALLOWED = [
        'image/jpeg' => ['ext' => 'jpg', 'type' => IMAGETYPE_JPEG],
        'image/png' => ['ext' => 'png', 'type' => IMAGETYPE_PNG],
        'image/webp' => ['ext' => 'webp', 'type' => IMAGETYPE_WEBP],
    ];

    /**
     * Returns a Persian refusal message, or null when the upload is acceptable.
     */
    public function validationError(UploadedFile $file): ?string
    {
        try {
            $this->inspect($file);

            return null;
        } catch (ValidationException $e) {
            $messages = $e->errors();

            return (string) (($messages['image'][0] ?? null) ?? ($messages['media'][0] ?? null) ?? 'فایل تصویر مجاز نیست.');
        }
    }

    /**
     * Validate the whole batch before writing anything: a bad file in the set leaves no
     * partial upload behind.
     *
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, string|null>  $alts
     * @return array<int, ProductMedia>
     */
    public function storeMany(Product $product, array $files, array $alts = []): array
    {
        $files = array_values($files);

        if ($files === []) {
            return [];
        }

        $existing = ProductMedia::query()
            ->where('product_id', $product->getKey())
            ->where('type', ProductMedia::TYPE_IMAGE)
            ->count();

        if ($existing + count($files) > self::MAX_PER_PRODUCT) {
            throw ValidationException::withMessages([
                'images' => 'حداکثر '.self::MAX_PER_PRODUCT.' تصویر برای هر محصول مجاز است؛ '
                    .'اکنون '.$existing.' تصویر ثبت شده است.',
            ]);
        }

        $decoded = [];

        foreach ($files as $index => $file) {
            $decoded[] = [
                'inspection' => $this->inspect($file),
                'alt' => $this->cleanAlt($alts[$index] ?? null),
            ];
        }

        $stored = [];

        foreach ($decoded as $item) {
            $stored[] = $this->writeImage($product, $item['inspection'], $item['alt']);
        }

        return $stored;
    }

    public function store(Product $product, UploadedFile $file, ?string $alt = null): ProductMedia
    {
        return $this->storeMany($product, [$file], [$alt])[0];
    }

    /**
     * Delete one image row and the three files behind it; if it was the cover, the next image
     * in order becomes the cover so the gallery always has one.
     */
    public function delete(ProductMedia $media): void
    {
        $wasCover = $media->is_cover;

        $this->deleteFiles($media);
        $media->delete();

        if ($wasCover) {
            $next = ProductMedia::query()
                ->where('product_id', $media->product_id)
                ->where('type', ProductMedia::TYPE_IMAGE)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($next !== null) {
                $next->forceFill(['is_cover' => true])->save();
            }
        }
    }

    /** Remove only the files of a product's media (used before a hard product delete). */
    public function deleteFilesForProduct(Product $product): void
    {
        $media = ProductMedia::query()->where('product_id', $product->getKey())->get();

        foreach ($media as $item) {
            $this->deleteFiles($item);
        }
    }

    public function setCover(Product $product, ProductMedia $media): void
    {
        if ($media->product_id !== $product->getKey() || $media->type !== ProductMedia::TYPE_IMAGE) {
            abort(404);
        }

        DB::transaction(function () use ($product, $media): void {
            ProductMedia::query()
                ->where('product_id', $product->getKey())
                ->where('type', ProductMedia::TYPE_IMAGE)
                ->update(['is_cover' => false]);

            $media->forceFill(['is_cover' => true])->save();
        });
    }

    /**
     * Alt text and ordering for existing image rows.
     *
     * @param  array<int|string, array<string, mixed>>  $rows  keyed by media id
     */
    public function syncMetadata(Product $product, array $rows, int|string|null $coverId = null): void
    {
        if ($rows === [] && ($coverId === null || $coverId === '')) {
            return;
        }

        DB::transaction(function () use ($product, $rows, $coverId): void {
            $images = ProductMedia::query()
                ->where('product_id', $product->getKey())
                ->where('type', ProductMedia::TYPE_IMAGE)
                ->get()
                ->keyBy('id');

            foreach ($rows as $id => $meta) {
                $media = $images->get((int) $id);

                if ($media === null) {
                    continue;
                }

                $media->alt = $this->cleanAlt($meta['alt'] ?? null);

                if (isset($meta['sort_order']) && is_numeric($meta['sort_order'])) {
                    $media->sort_order = max(0, min(9999, (int) $meta['sort_order']));
                }

                $media->save();
            }

            if ($coverId !== null && $coverId !== '') {
                $cover = $images->get((int) $coverId);

                if ($cover !== null) {
                    ProductMedia::query()
                        ->where('product_id', $product->getKey())
                        ->where('type', ProductMedia::TYPE_IMAGE)
                        ->update(['is_cover' => false]);
                    $cover->forceFill(['is_cover' => true])->save();
                }
            }

            $this->ensureCover($product, $images->pluck('id')->all());
        });
    }

    /**
     * Delete files under products/ that no `cat_product_media` row references and that are
     * older than the threshold — the cleanup command for abandoned uploads.
     */
    public function pruneOrphans(int $olderThanMinutes = 24, bool $dryRun = false): int
    {
        $disk = Storage::disk(ProductMedia::disk());
        $referenced = [];

        ProductMedia::query()
            ->where(function ($query): void {
                $query->whereNotNull('path')
                    ->orWhereNotNull('thumb_path')
                    ->orWhereNotNull('medium_path');
            })
            ->get(['path', 'thumb_path', 'medium_path'])
            ->each(function (ProductMedia $media) use (&$referenced): void {
                foreach ([$media->path, $media->thumb_path, $media->medium_path] as $path) {
                    if ($path !== null && $path !== '') {
                        $referenced[$path] = true;
                    }
                }
            });

        $cutoff = time() - max(0, $olderThanMinutes) * 60;
        $deleted = 0;

        foreach ($disk->allFiles('products') as $file) {
            if (isset($referenced[$file])) {
                continue;
            }

            if ($disk->lastModified($file) > $cutoff) {
                continue;
            }

            if (! $dryRun) {
                $disk->delete($file);
            }

            $deleted++;
        }

        return $deleted;
    }

    /**
     * Full server-side inspection. Throws a ValidationException carrying a Persian message;
     * returns the decoded GD source only after every check has passed.
     *
     * @return array{gd: GdImage, ext: string, width: int, height: int, type: int}
     */
    private function inspect(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            $this->refuse('بارگذاری فایل ناموفق بود؛ دوباره تلاش کنید.');
        }

        $name = $file->getClientOriginalName();

        if (str_contains($name, "\0")) {
            $this->refuse('نام فایل حاوی کاراکتر نامعتبر است.');
        }

        if ($name === '' || basename($name) !== $name || str_contains($name, '\\')) {
            $this->refuse('نام فایل نامعتبر است.');
        }

        if (preg_match('/\.(?:php[0-9]?|phtml|phar|asp|aspx|jsp|html?|xhtml|svg|gif|pdf|js|mjs|cgi|pl|py|sh|exe|bat|cmd|com|htaccess)\./i', $name) === 1) {
            $this->refuse('نام فایل دارای پسوند دوگانه یا غیرمجاز است.');
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $this->refuse('فقط تصویر با پسوند jpg، png یا webp مجاز است.');
        }

        $path = $file->getRealPath();

        if ($path === false || ! is_file($path)) {
            $this->refuse('فایل بارگذاری‌شده پیدا نشد.');
        }

        $size = filesize($path);

        if ($size === false || $size <= 0) {
            $this->refuse('فایل تصویر خالی است.');
        }

        if ($size > self::MAX_BYTES) {
            $this->refuse('حجم هر تصویر حداکثر ۵ مگابایت است.');
        }

        $contents = file_get_contents($path);

        if ($contents === false || $contents === '') {
            $this->refuse('فایل تصویر خالی است.');
        }

        // A real photograph or screenshot has no reason to carry server-side script markers;
        // a polyglot (valid image + embedded PHP/HTML payload) is refused outright.
        if (preg_match('/<\?(?:php|=)|<script\b/i', $contents) === 1) {
            $this->refuse('محتوای فایل تصویر نامعتبر است.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        if (! is_string($mime) || ! isset(self::ALLOWED[$mime])) {
            $this->refuse('نوع واقعی فایل مجاز نیست؛ تنها JPEG، PNG و WebP پذیرفته می‌شود.');
        }

        $allowed = self::ALLOWED[$mime];
        $info = @getimagesizefromstring($contents);

        if ($info === false) {
            $this->refuse('ساختار فایل تصویر معتبر نیست.');
        }

        [$width, $height, $imageType] = [(int) $info[0], (int) $info[1], (int) $info[2]];

        if ($imageType !== $allowed['type']) {
            $this->refuse('نوع واقعی فایل با ساختار تصویر هم‌خوانی ندارد.');
        }

        if ($width <= 0 || $height <= 0) {
            $this->refuse('ابعاد تصویر نامعتبر است.');
        }

        if ($width > self::MAX_EDGE || $height > self::MAX_EDGE || $width * $height > self::MAX_PIXELS) {
            $this->refuse('ابعاد تصویر بیش از حد مجاز است (حداکثر ۸۰۰۰ پیکسل در هر بُعد).');
        }

        $gd = @imagecreatefromstring($contents);

        if (! $gd instanceof GdImage) {
            $this->refuse('فایل تصویر قابل پردازش نیست.');
        }

        if (imagesx($gd) !== $width || imagesy($gd) !== $height) {
            $this->refuse('ابعاد تصویر با محتوای فایل هم‌خوانی ندارد.');
        }

        $trueColor = imageistruecolor($gd) ? $gd : imagecreatetruecolor($width, $height);

        if (! imageistruecolor($gd)) {
            imagealphablending($trueColor, false);
            imagesavealpha($trueColor, true);
            imagecopy($trueColor, $gd, 0, 0, 0, 0, $width, $height);
        }

        return ['gd' => $trueColor, 'ext' => $allowed['ext'], 'width' => $width, 'height' => $height, 'type' => $allowed['type']];
    }

    /**
     * Write the full / medium / thumb renditions (all re-encoded from the decoded pixels)
     * under a random name and create the media row.
     *
     * @param  array{gd: GdImage, ext: string, width: int, height: int, type: int}  $inspection
     */
    private function writeImage(Product $product, array $inspection, ?string $alt): ProductMedia
    {
        $disk = Storage::disk(ProductMedia::disk());
        $directory = 'products/'.$product->getKey();
        $token = bin2hex(random_bytes(16));
        $ext = $inspection['ext'];

        $fullPath = $directory.'/'.$token.'.'.$ext;
        $mediumPath = $directory.'/'.$token.'-medium.'.$ext;
        $thumbPath = $directory.'/'.$token.'-thumb.'.$ext;

        $full = $this->render($inspection['gd'], self::FULL_EDGE, $ext);
        $medium = $this->render($inspection['gd'], self::MEDIUM_EDGE, $ext);
        $thumb = $this->render($inspection['gd'], self::THUMB_EDGE, $ext);

        $written = [];

        try {
            foreach ([[$fullPath, $full['bytes']], [$mediumPath, $medium['bytes']], [$thumbPath, $thumb['bytes']]] as [$path, $bytes]) {
                if (! $disk->put($path, $bytes)) {
                    throw new \RuntimeException('Could not write uploaded image.');
                }
                $written[] = $path;
            }

            $existingImages = ProductMedia::query()
                ->where('product_id', $product->getKey())
                ->where('type', ProductMedia::TYPE_IMAGE);

            $isFirst = ! (clone $existingImages)->exists();
            $sortOrder = (int) ((clone $existingImages)->max('sort_order') ?? -1) + 1;

            return ProductMedia::query()->create([
                'product_id' => $product->getKey(),
                'type' => ProductMedia::TYPE_IMAGE,
                'url' => $disk->url($fullPath),
                'path' => $fullPath,
                'thumb_path' => $thumbPath,
                'medium_path' => $mediumPath,
                'width' => $full['width'],
                'height' => $full['height'],
                'alt' => $alt,
                'sort_order' => $sortOrder,
                'is_cover' => $isFirst,
            ]);
        } catch (Throwable $e) {
            foreach ($written as $path) {
                $disk->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Decode-and-re-encode one rendition: a fresh truecolor canvas filled with pixels from
     * the source. Nothing from the source file's byte stream (EXIF, comments, trailing
     * payload) survives — only pixel values do.
     *
     * @return array{bytes: string, width: int, height: int}
     */
    private function render(GdImage $source, int $maxEdge, string $ext): array
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1.0, $maxEdge / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        ob_start();

        $ok = match ($ext) {
            'png' => imagepng($canvas, null, 6),
            'webp' => imagewebp($canvas, null, 85),
            default => imagejpeg($canvas, null, 85),
        };

        $bytes = (string) ob_get_clean();

        if ($ok !== true || $bytes === '') {
            $this->refuse('پردازش تصویر ناموفق بود.');
        }

        return ['bytes' => $bytes, 'width' => $width, 'height' => $height];
    }

    private function deleteFiles(ProductMedia $media): void
    {
        if (! $media->isUploaded()) {
            return;
        }

        $disk = Storage::disk(ProductMedia::disk());

        foreach ([$media->path, $media->thumb_path, $media->medium_path] as $path) {
            if ($path !== null && $path !== '') {
                $disk->delete($path);
            }
        }
    }

    /**
     * Guarantee exactly one cover among the product's images (the lowest sort_order wins when
     * none is flagged).
     *
     * @param  array<int, int>  $imageIds
     */
    private function ensureCover(Product $product, array $imageIds): void
    {
        $images = ProductMedia::query()
            ->where('product_id', $product->getKey())
            ->where('type', ProductMedia::TYPE_IMAGE)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($images->isEmpty()) {
            return;
        }

        $covers = $images->where('is_cover', true);

        if ($covers->count() === 1) {
            return;
        }

        $winner = $covers->first() ?? $images->first();

        ProductMedia::query()
            ->where('product_id', $product->getKey())
            ->where('type', ProductMedia::TYPE_IMAGE)
            ->update(['is_cover' => false]);

        $winner->forceFill(['is_cover' => true])->save();
    }

    private function cleanAlt(mixed $alt): ?string
    {
        if (! is_string($alt)) {
            return null;
        }

        $clean = trim($alt);

        return $clean === '' ? null : Str::limit($clean, 200, '');
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['image' => $message]);
    }
}
