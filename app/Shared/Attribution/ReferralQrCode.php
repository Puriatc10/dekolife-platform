<?php

declare(strict_types=1);

namespace App\Shared\Attribution;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR image of a marketer link (پیوست ۵ بند ۱).
 *
 * Rendered server-side as SVG so the marketer panel needs no JavaScript, the code is never
 * built in the browser, and the payload is exactly the link the attribution resolver accepts.
 */
final class ReferralQrCode
{
    public function svg(string $payload, int $size = 220): string
    {
        $writer = new Writer(
            new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd),
        );

        return $writer->writeString($payload);
    }
}
