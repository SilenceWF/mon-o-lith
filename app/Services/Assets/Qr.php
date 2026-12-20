<?php

namespace App\Services\Assets;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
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

    /** A picture file needs the GD extension (email programs do not show inline SVG). */
    public function canMakePng(): bool
    {
        return $this->available() && function_exists('imagecreate') && function_exists('imagepng');
    }

    /** @return string|null PNG bytes (black on white, with a quiet zone), or null when GD is missing */
    public function png(string $text, int $module = 8): ?string
    {
        if (! $this->canMakePng()) {
            return null;
        }
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $cells = $matrix->getWidth();
        $quiet = 4;
        $size = ($cells + 2 * $quiet) * $module;
        $image = imagecreate($size, $size);
        imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        for ($y = 0; $y < $cells; $y++) {
            for ($x = 0; $x < $cells; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $left = ($x + $quiet) * $module;
                    $top = ($y + $quiet) * $module;
                    imagefilledrectangle($image, $left, $top, $left + $module - 1, $top + $module - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    /** @return string an <svg> element, black on white with a quiet zone, ready to print */
    public function svg(string $text, int $size = 220, ?string $label = null): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd));
        $svg = $writer->writeString($text);

        // Drop the XML declaration (it is inline), and make it scale with its box.
        $svg = (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
        $svg = (string) preg_replace('/<svg /', '<svg class="qr" role="img" '.($label !== null ? 'aria-label="'.e($label).'" ' : '').'', $svg, 1);

        return $svg;
    }
}
