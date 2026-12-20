<?php

namespace App\Services\Boards;

use App\Models\Board;
use App\Models\BoardElement;
use Illuminate\Support\Facades\Cache;

/** A small picture of a board for the list: the boxes of what is on it, drawn as SVG. Made once per revision, then kept. */
class BoardPreview
{
    private const FILL = [
        'yellow' => '#ffd966', 'orange' => '#ffb36b', 'red' => '#ff8f8a', 'pink' => '#ffa8d1', 'purple' => '#c4a8ff',
        'blue' => '#8cc8ff', 'teal' => '#7ddcd0', 'green' => '#a6e08f', 'gray' => '#cfcdd4', 'white' => '#ffffff', 'black' => '#2a2530', 'none' => 'none',
    ];

    public function svg(Board $board): string
    {
        return Cache::remember("board-preview:v2:{$board->id}:{$board->rev}", now()->addDays(7), fn () => $this->draw($board));
    }

    private function draw(Board $board): string
    {
        $els = BoardElement::query()->where('board_id', $board->id)->live()->orderBy('z')->limit(250)->get(['type', 'x', 'y', 'w', 'h', 'props']);
        if ($els->isEmpty()) {
            return '';
        }

        // The picture frames where most of the board is: one stray note a mile away must not shrink everything else to a dot.
        $els = $this->mostlyTogether($els);
        $minX = $els->min('x');
        $minY = $els->min('y');
        $maxX = $els->max(fn ($e) => $e->x + $e->w);
        $maxY = $els->max(fn ($e) => $e->y + $e->h);
        $w = max(1.0, $maxX - $minX);
        $h = max(1.0, $maxY - $minY);
        $pad = max($w, $h) * 0.06;

        $out = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="'.round($minX - $pad).' '.round($minY - $pad).' '.round($w + 2 * $pad).' '.round($h + 2 * $pad).'" preserveAspectRatio="xMidYMid meet" aria-hidden="true">';
        foreach ($els as $e) {
            $p = $e->props ?? [];
            $color = $p['color'] ?? $p['fill'] ?? null;
            $fill = self::FILL[$color] ?? (is_string($color) && str_starts_with($color, '#') ? $color : '#ffffff');
            $x = round($e->x);
            $y = round($e->y);
            $bw = max(2, round($e->w));
            $bh = max(2, round($e->h));
            $r = round(min($bw, $bh) * 0.08);
            $out .= match ($e->type) {
                'frame' => "<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"$bh\" rx=\"$r\" fill=\"{$fill}\" fill-opacity=\".22\" stroke=\"{$fill}\" stroke-width=\"".round(max($w, $h) * 0.004).'"/>',
                'shape' => ($p['kind'] ?? 'rect') === 'ellipse'
                    ? '<ellipse cx="'.round($e->x + $e->w / 2).'" cy="'.round($e->y + $e->h / 2).'" rx="'.round($bw / 2).'" ry="'.round($bh / 2)."\" fill=\"{$fill}\" opacity=\".85\"/>"
                    : "<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"$bh\" rx=\"$r\" fill=\"{$fill}\" opacity=\".85\"/>",
                'line', 'pen' => "<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"".max($bh, round(max($w, $h) * 0.006)).'" fill="#8a8290" opacity=".5"/>',
                'text' => "<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"".max(4, round($bh * 0.45)).'" rx="2" fill="#8a8290" opacity=".55"/>',
                'image' => "<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"$bh\" rx=\"$r\" fill=\"#b9b4c0\"/>",
                default => "<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"$bh\" rx=\"$r\" fill=\"{$fill}\"/>",
            };
        }

        return $out.'</svg>';
    }

    /** The items near the middle of the pack: those within a few typical distances of the median centre. */
    private function mostlyTogether($els)
    {
        if ($els->count() < 5) {
            return $els;
        }
        $cx = $els->map(fn ($e) => $e->x + $e->w / 2)->sort()->values();
        $cy = $els->map(fn ($e) => $e->y + $e->h / 2)->sort()->values();
        $mid = intdiv($els->count(), 2);
        [$mx, $my] = [$cx[$mid], $cy[$mid]];
        $spread = max(400.0, ($cx[(int) floor($els->count() * 0.75)] - $cx[(int) floor($els->count() * 0.25)]) * 3, ($cy[(int) floor($els->count() * 0.75)] - $cy[(int) floor($els->count() * 0.25)]) * 3);
        $near = $els->filter(fn ($e) => abs($e->x + $e->w / 2 - $mx) <= $spread && abs($e->y + $e->h / 2 - $my) <= $spread);

        return $near->isEmpty() ? $els : $near->values();
    }
}
