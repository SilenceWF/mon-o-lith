<?php

namespace App\Support;

use App\Packs\PackLoader;

/**
 * The picture on the home screen. Drawn on the server from the company's accent colour (and the company's own icon when it
 * uploaded a square PNG), so it always matches the Hub and no design tool is needed. Cached on disk.
 *
 *   any        rounded square, transparent corners (desktop, Android)
 *   maskable   full square with the mark kept inside the safe zone (Android crops it to its own shape)
 *   apple      full square (iOS rounds it itself)
 *   badge      white mark on transparent, for the little status-bar symbol of a notification
 */
class PwaIcon
{
    public const KINDS = ['any', 'maskable', 'apple', 'badge'];

    public const SIZES = [96, 180, 192, 512];

    /** Can icons be drawn here? (They need the GD extension.) */
    public function available(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    /** @return string path of a PNG file */
    public function file(string $kind, int $size): string
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'any';
        $size = in_array($size, self::SIZES, true) ? $size : 192;
        $brand = $this->brand();
        $own = $this->ownIcon();
        $hash = substr(sha1($brand.($own['hash'] ?? '').'|v1'), 0, 10);
        $dir = storage_path('app/pwa');
        $path = "$dir/$kind-$size-$hash.png";
        if (! is_file($path)) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $image = isset($own['path']) ? @imagecreatefrompng($own['path']) : false;
            file_put_contents($path, $this->draw($kind, $size, $brand, $image ?: null));
        }

        return $path;
    }

    /** Changes whenever the icon would look different (for cache busting). Cheap: it runs on every page. */
    public function version(): string
    {
        return substr(sha1($this->brand().($this->ownIcon()['hash'] ?? '').'|v1'), 0, 8);
    }

    public function brand(): string
    {
        $colors = PackLoader::normaliseColors((array) setting('branding.colors', []));
        $primary = $colors['light']['primary'] ?? null;

        return is_string($primary) && preg_match('/^#[0-9a-fA-F]{6}$/', $primary) ? strtolower($primary) : '#f08a24';
    }

    /** The company's own icon, when it uploaded a square PNG of at least 96 px. Only looked at, not decoded. @return array{hash?: string, path?: string} */
    private function ownIcon(): array
    {
        $path = app(Favicon::class)->path();
        if (! $path || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'png' || ! is_file($path)) {
            return [];
        }
        $size = @getimagesize($path);
        if (! $size || min($size[0], $size[1]) < 96 || abs($size[0] - $size[1]) / max($size[0], $size[1]) > 0.1) {
            return [];
        }

        return ['hash' => filemtime($path).':'.filesize($path), 'path' => $path];
    }

    private function draw(string $kind, int $size, string $brand, ?\GdImage $own): string
    {
        $big = $size * 4; // drawn large and scaled down: smooth edges
        $im = imagecreatetruecolor($big, $big);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);

        [$r, $g, $b] = sscanf($brand, '#%02x%02x%02x');
        $on = contrast_color($brand);
        [$or, $og, $ob] = sscanf($on, '#%02x%02x%02x');
        $bg = imagecolorallocate($im, $r, $g, $b);

        if ($kind === 'badge') {
            $this->mark($im, $big, 0.84, imagecolorallocate($im, 255, 255, 255), null);
        } else {
            $bleed = $kind !== 'any';
            if ($bleed) {
                imagefilledrectangle($im, 0, 0, $big, $big, $bg);
            } else {
                $this->roundRect($im, 0, 0, $big - 1, $big - 1, (int) ($big * 0.22), $bg);
            }
            if ($own) {
                $inner = (int) ($big * ($kind === 'maskable' ? 0.56 : ($bleed ? 0.64 : 0.74)));
                $x = (int) (($big - $inner) / 2);
                imagecopyresampled($im, $own, $x, $x, 0, 0, $inner, $inner, imagesx($own), imagesy($own));
            } else {
                $this->mark($im, $big, $kind === 'maskable' ? 0.42 : 0.52, imagecolorallocate($im, $or, $og, $ob), imagecolorallocatealpha($im, $or, $og, $ob, 60));
            }
        }

        $out = imagecreatetruecolor($size, $size);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $big, $big);

        ob_start();
        imagepng($out, null, 9);

        return (string) ob_get_clean();
    }

    /** The Hub's mark: four tiles (an overview of apps). */
    private function mark(\GdImage $im, int $big, float $share, int $solid, ?int $soft): void
    {
        $area = (int) ($big * $share);
        $gap = (int) ($area * 0.1);
        $tile = (int) (($area - $gap) / 2);
        $x0 = (int) (($big - $area) / 2);
        $y0 = $x0;
        $radius = (int) ($tile * 0.26);
        foreach ([[0, 0, $solid], [1, 0, $solid], [0, 1, $solid], [1, 1, $soft ?? $solid]] as [$cx, $cy, $color]) {
            $this->roundRect($im, $x0 + $cx * ($tile + $gap), $y0 + $cy * ($tile + $gap), $x0 + $cx * ($tile + $gap) + $tile, $y0 + $cy * ($tile + $gap) + $tile, $radius, $color);
        }
    }

    private function roundRect(\GdImage $im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
        }
    }
}
