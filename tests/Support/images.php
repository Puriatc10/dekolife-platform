<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;

/*
 * Fixtures for the product-gallery upload tests. Real image bytes are produced with GD (the
 * same extension the application uses), so finfo sees genuine jpeg/png/webp content.
 */

function imageBytes(string $format, int $width = 640, int $height = 480, int $seed = 1): string
{
    $image = imagecreatetruecolor($width, $height);
    $background = imagecolorallocate($image, (33 * $seed) % 255, 102, 204);
    $foreground = imagecolorallocate($image, 250, 250, 250);
    imagefilledrectangle($image, 0, 0, $width, $height, $background);
    imagefilledrectangle($image, 8, 8, max(9, $width - 8), max(10, $height - 8), $foreground);

    ob_start();

    match ($format) {
        'png' => imagepng($image),
        'webp' => imagewebp($image, null, 90),
        default => imagejpeg($image, null, 90),
    };

    return (string) ob_get_clean();
}

function imageUpload(string $bytes, string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

function jpegUpload(string $name = 'photo.jpg', int $width = 640, int $height = 480): UploadedFile
{
    return imageUpload(imageBytes('jpeg', $width, $height), $name);
}

function pngUpload(string $name = 'photo.png', int $width = 640, int $height = 480): UploadedFile
{
    return imageUpload(imageBytes('png', $width, $height), $name);
}

function webpUpload(string $name = 'photo.webp', int $width = 640, int $height = 480): UploadedFile
{
    return imageUpload(imageBytes('webp', $width, $height), $name);
}

/**
 * A valid JPEG carrying an APP1 segment whose ASCII marker stands in for EXIF/GPS metadata.
 * Re-encoding must drop the whole segment.
 */
function jpegWithMetadataMarker(string $jpegBytes, string $marker): string
{
    $payload = "Exif\0\0".$marker;
    $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    return substr($jpegBytes, 0, 2).$segment.substr($jpegBytes, 2);
}

/** Shortest PNG header declaring the given dimensions (used for decompression-bomb probes). */
function pngHeaderWithDimensions(int $width, int $height): string
{
    $signature = "\x89PNG\r\n\x1a\n";
    $data = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
    $chunk = pack('N', strlen($data)).'IHDR'.$data.pack('N', crc32('IHDR'.$data));

    return $signature.$chunk;
}
