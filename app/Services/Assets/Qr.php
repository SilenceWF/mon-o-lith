<?php

namespace App\Services\Assets;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR codes as inline SVG (sharp at any print size, nothing stored, no image library needed). */
class Qr
{
    /** Is the QR library there? (It comes with `composer install`.) */
    public function available(): bool
    {
        return class_exists(Writer::class);
    }

    /** @return string an <svg> element, black on white with a quiet zone, ready to print */
    public function svg(string $text, int $size = 220): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd));
        $svg = $writer->writeString($text);

        // Drop the XML declaration (it is inline), and make it scale with its box.
        $svg = (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
        $svg = (string) preg_replace('/<svg /', '<svg class="qr" role="img" ', $svg, 1);

        return $svg;
    }
}
