<?php

namespace App\Services\Boards;

use App\Models\Board;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pictures on a board: checked by what the bytes really are, decoded and re-encoded as WebP (which drops metadata and
 * anything appended to the file) and kept in private storage, served only to people who may open the board.
 */
class ImageStore
{
    public const MAX_KB = 2048;

    public const MAX_EDGE = 1600;

    public const MAX_PER_BOARD = 60;

    public static function path(Board $board, string $file): string
    {
        return $board->dir().'/'.$file.'.webp';
    }

    /** @throws InvalidArgumentException with a translated message */
    public function store(Board $board, UploadedFile $upload): array
    {
        $path = $upload->getRealPath();
        if (! $path || ! is_file($path)) {
            throw new InvalidArgumentException(__('boards.image.invalid'));
        }
        if (filesize($path) > self::MAX_KB * 1024) {
            throw new InvalidArgumentException(__('boards.image.too_large', ['mb' => self::MAX_KB / 1024]));
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $info = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) ? @getimagesize($path) : false;
        if (! $info || $info[0] < 1 || $info[1] < 1) {
            throw new InvalidArgumentException(__('boards.image.invalid'));
        }
        if ($info[0] * $info[1] > 24_000_000) {
            throw new InvalidArgumentException(__('boards.image.dimensions'));
        }
        if (is_dir($board->dir()) && count(glob($board->dir().'/*.webp') ?: []) >= self::MAX_PER_BOARD) {
            throw new InvalidArgumentException(__('boards.image.limit', ['max' => self::MAX_PER_BOARD]));
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));
        if (! $source) {
            throw new InvalidArgumentException(__('boards.image.invalid'));
        }

        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_EDGE / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $target = imagecreatetruecolor($tw, $th);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 255, 255, 255, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);

        if (! is_dir($board->dir()) && ! @mkdir($board->dir(), 0775, true) && ! is_dir($board->dir())) {
            throw new InvalidArgumentException(__('boards.image.invalid'));
        }
        $file = Str::lower(Str::random(24));
        $ok = imagewebp($target, self::path($board, $file), 82);
        if (! $ok) {
            throw new InvalidArgumentException(__('boards.image.invalid'));
        }

        return ['file' => $file, 'w' => $tw, 'h' => $th];
    }
}
