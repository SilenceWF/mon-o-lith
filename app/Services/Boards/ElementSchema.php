<?php

namespace App\Services\Boards;

/**
 * What a board element may contain. Everything the browser sends goes through here: unknown fields are dropped,
 * numbers are clamped, text is cut to length and colours are either a name from the palette or #rrggbb, so a
 * stored element can never carry markup, styles or oversized data to the people who open the board.
 */
final class ElementSchema
{
    public const TYPES = ['sticky', 'text', 'shape', 'line', 'pen', 'frame', 'image'];

    public const COLORS = ['yellow', 'orange', 'red', 'pink', 'purple', 'blue', 'teal', 'green', 'gray', 'white', 'black', 'none'];

    public const SHAPES = ['rect', 'round', 'ellipse', 'diamond', 'triangle'];

    public const HEADS = ['none', 'arrow', 'dot'];

    public const MAX_TEXT = 4000;

    public const MAX_POINTS = 1500;

    public const LIMIT = 100_000;

    /** Props each type may carry. */
    private const PROPS = [
        'sticky' => ['text', 'color', 'fs'],
        'text' => ['text', 'color', 'fs', 'bold', 'italic', 'align'],
        'shape' => ['kind', 'fill', 'stroke', 'text', 'fs', 'bold', 'align'],
        'line' => ['a', 'b', 'color', 'width', 'dash', 'head', 'tail', 'curve'],
        'pen' => ['pts', 'color', 'width'],
        'frame' => ['title', 'color'],
        'image' => ['file', 'alt'],
    ];

    /**
     * Clean one element sent by the browser.
     *
     * @param  array<string, mixed>  $op  {id, type?, x?, y?, w?, h?, z?, locked?, props?, del?}
     * @return array{eid: string, del: bool, fields: array<string, mixed>, props: ?array<string, mixed>}|null null when it is not usable
     */
    public static function clean(array $op): ?array
    {
        $eid = $op['id'] ?? null;
        if (! is_string($eid) || ! preg_match('/^[A-Za-z0-9_-]{6,26}$/', $eid)) {
            return null;
        }
        if (! empty($op['del'])) {
            return ['eid' => $eid, 'del' => true, 'fields' => [], 'props' => null];
        }

        $type = $op['type'] ?? null;
        if ($type !== null && (! is_string($type) || ! in_array($type, self::TYPES, true))) {
            return null;
        }

        $fields = [];
        if ($type !== null) {
            $fields['type'] = $type;
        }
        foreach (['x', 'y'] as $k) {
            if (array_key_exists($k, $op)) {
                $fields[$k] = self::num($op[$k], -self::LIMIT, self::LIMIT);
            }
        }
        foreach (['w', 'h'] as $k) {
            if (array_key_exists($k, $op)) {
                $fields[$k] = self::num($op[$k], 0, self::LIMIT);
            }
        }
        if (array_key_exists('z', $op)) {
            $fields['z'] = (int) self::num($op['z'], -1_000_000, 1_000_000);
        }
        if (array_key_exists('locked', $op)) {
            $fields['locked'] = (bool) $op['locked'];
        }

        // "props" present = the whole set of properties; absent = leave them as they are.
        $props = isset($op['props']) && is_array($op['props']) ? $op['props'] : null;

        return ['eid' => $eid, 'del' => false, 'fields' => $fields, 'props' => $props];
    }

    /**
     * Keep only what $type may hold, in a safe form.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    public static function props(string $type, array $props): array
    {
        $out = [];
        foreach (self::PROPS[$type] ?? [] as $key) {
            if (! array_key_exists($key, $props)) {
                continue;
            }
            $clean = self::prop($type, $key, $props[$key]);
            if ($clean !== null) {
                $out[$key] = $clean;
            }
        }

        return $out;
    }

    private static function prop(string $type, string $key, mixed $v): mixed
    {
        switch ($key) {
            case 'text':
                return is_string($v) ? mb_substr(self::text($v), 0, self::MAX_TEXT) : null;
            case 'title':
            case 'alt':
                return is_string($v) ? mb_substr(self::text($v), 0, 160) : null;
            case 'color':
            case 'fill':
            case 'stroke':
                return self::color($v);
            case 'fs':
                return is_numeric($v) ? (int) self::num($v, 8, 240) : null;
            case 'width':
                return is_numeric($v) ? (int) self::num($v, 1, 40) : null;
            case 'bold':
            case 'italic':
            case 'dash':
            case 'curve':
                return (bool) $v;
            case 'align':
                return in_array($v, ['left', 'center', 'right'], true) ? $v : null;
            case 'kind':
                return in_array($v, self::SHAPES, true) ? $v : null;
            case 'head':
            case 'tail':
                return in_array($v, self::HEADS, true) ? $v : null;
            case 'file':
                return is_string($v) && preg_match('/^[a-z0-9]{8,40}$/', $v) ? $v : null;
            case 'a':
            case 'b':
                return self::end($v);
            case 'pts':
                return self::points($v);
        }

        return null;
    }

    private static function text(string $s): string
    {
        // No control characters (a line break and a tab are fine).
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    }

    public static function color(mixed $v): ?string
    {
        if (! is_string($v)) {
            return null;
        }
        if (in_array($v, self::COLORS, true)) {
            return $v;
        }

        return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;
    }

    /** One end of a line or arrow: a point, optionally fixed to another element. */
    private static function end(mixed $v): ?array
    {
        if (! is_array($v) || ! isset($v['x'], $v['y']) || ! is_numeric($v['x']) || ! is_numeric($v['y'])) {
            return null;
        }
        $end = ['x' => self::num($v['x'], -self::LIMIT, self::LIMIT), 'y' => self::num($v['y'], -self::LIMIT, self::LIMIT)];
        if (isset($v['id']) && is_string($v['id']) && preg_match('/^[A-Za-z0-9_-]{6,26}$/', $v['id'])) {
            $end['id'] = $v['id'];
        }

        return $end;
    }

    /** A pen stroke: [[x, y], …] relative to the element, thinned to the allowed length. */
    private static function points(mixed $v): ?array
    {
        if (! is_array($v)) {
            return null;
        }
        $v = array_values($v);
        $out = [];
        foreach (array_slice($v, 0, self::MAX_POINTS) as $p) {
            if (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
                $out[] = [round(self::num($p[0], -self::LIMIT, self::LIMIT), 1), round(self::num($p[1], -self::LIMIT, self::LIMIT), 1)];
            }
        }

        return $out === [] ? null : $out;
    }

    private static function num(mixed $v, float $min, float $max): float
    {
        $n = is_numeric($v) ? (float) $v : 0.0;
        if (! is_finite($n)) {
            $n = 0.0;
        }

        return max($min, min($max, $n));
    }
}
