<?php

namespace App\Services\Boards;

use Illuminate\Support\Str;

/** Starting points for a new board. Each returns the element changes to push, with the words in the language of whoever creates the board. */
class BoardTemplates
{
    public const KEYS = ['blank', 'kanban', 'retro', 'brainstorm', 'swot', 'meeting', 'weekly', 'announcement'];

    /** Icons and the order they are offered in. */
    public const ICONS = [
        'blank' => 'bx-file-blank', 'kanban' => 'bx-columns', 'retro' => 'bx-refresh', 'brainstorm' => 'bx-bulb',
        'swot' => 'bx-grid-alt', 'meeting' => 'bx-notepad', 'weekly' => 'bx-calendar-week', 'announcement' => 'bx-news',
    ];

    private int $z = 0;

    /** @return array<int, array<string, mixed>> */
    public function build(string $key): array
    {
        $this->z = 0;

        return match ($key) {
            'kanban' => $this->columns(['todo' => 'gray', 'doing' => 'blue', 'done' => 'green'], 'kanban', ['todo' => 2, 'doing' => 1, 'done' => 0]),
            'retro' => $this->columns(['well' => 'green', 'improve' => 'orange', 'actions' => 'blue'], 'retro', ['well' => 2, 'improve' => 2, 'actions' => 1]),
            'brainstorm' => $this->brainstorm(),
            'swot' => $this->swot(),
            'meeting' => $this->meeting(),
            'weekly' => $this->weekly(),
            'announcement' => $this->announcement(),
            default => [],
        };
    }

    private function columns(array $cols, string $tpl, array $samples): array
    {
        $ops = [];
        $x = 0;
        foreach ($cols as $col => $color) {
            $ops[] = $this->frame($x, 0, 340, 620, __("boards.templates.$tpl.$col"), $color);
            for ($i = 0; $i < ($samples[$col] ?? 0); $i++) {
                $ops[] = $this->sticky($x + 70, 90 + $i * 210, __("boards.templates.$tpl.sample"), ['yellow', 'pink', 'blue'][($i + count($ops)) % 3]);
            }
            $x += 380;
        }

        return $ops;
    }

    private function brainstorm(): array
    {
        $ops = [$this->shape(-170, -90, 340, 180, 'ellipse', __('boards.templates.brainstorm.topic'), 'purple')];
        $spots = [[-640, -330], [-130, -420], [380, -330], [-640, 190], [-130, 280], [380, 190]];
        $colors = ['yellow', 'pink', 'green', 'blue', 'orange', 'teal'];
        foreach ($spots as $i => [$x, $y]) {
            $ops[] = $this->sticky($x, $y, __('boards.templates.brainstorm.idea', ['n' => $i + 1]), $colors[$i]);
        }

        return $ops;
    }

    private function swot(): array
    {
        $ops = [];
        foreach (['strengths' => [0, 0, 'green'], 'weaknesses' => [520, 0, 'red'], 'opportunities' => [0, 420, 'blue'], 'threats' => [520, 420, 'orange']] as $k => [$x, $y, $c]) {
            $ops[] = $this->frame($x, $y, 480, 380, __("boards.templates.swot.$k"), $c);
        }

        return $ops;
    }

    private function meeting(): array
    {
        $ops = [$this->text(0, -90, __('boards.templates.meeting.title'), 40, true)];
        foreach (['agenda' => [0, 0, 'blue'], 'notes' => [440, 0, 'gray'], 'decisions' => [880, 0, 'green'], 'actions' => [880, 440, 'orange']] as $k => [$x, $y, $c]) {
            $ops[] = $this->frame($x, $y, 400, $k === 'decisions' || $k === 'actions' ? 400 : 860, __("boards.templates.meeting.$k"), $c);
        }

        return $ops;
    }

    private function weekly(): array
    {
        $ops = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $i => $day) {
            $ops[] = $this->frame($i * 340, 0, 320, 560, __("boards.templates.weekly.$day"), ['blue', 'teal', 'green', 'orange', 'pink'][$i]);
        }

        return $ops;
    }

    private function announcement(): array
    {
        return [
            $this->text(0, 0, __('boards.templates.announcement.headline'), 56, true),
            $this->text(0, 110, __('boards.templates.announcement.body'), 24, false, 760),
            $this->sticky(820, 10, __('boards.templates.announcement.note'), 'yellow'),
        ];
    }

    // ── Pieces ────────────────────────────────────────────────────────────────────────────────

    private function id(): string
    {
        return Str::lower(Str::random(14));
    }

    private function frame(float $x, float $y, float $w, float $h, string $title, string $color): array
    {
        return ['id' => $this->id(), 'type' => 'frame', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'z' => --$this->z - 1000, 'props' => ['title' => $title, 'color' => $color]];
    }

    private function sticky(float $x, float $y, string $text, string $color): array
    {
        return ['id' => $this->id(), 'type' => 'sticky', 'x' => $x, 'y' => $y, 'w' => 200, 'h' => 200, 'z' => ++$this->z, 'props' => ['text' => $text, 'color' => $color, 'fs' => 20]];
    }

    private function text(float $x, float $y, string $text, int $fs, bool $bold, float $w = 700): array
    {
        return ['id' => $this->id(), 'type' => 'text', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $fs * 1.6, 'z' => ++$this->z, 'props' => ['text' => $text, 'fs' => $fs, 'bold' => $bold, 'color' => 'black', 'align' => 'left']];
    }

    private function shape(float $x, float $y, float $w, float $h, string $kind, string $text, string $fill): array
    {
        return ['id' => $this->id(), 'type' => 'shape', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'z' => ++$this->z, 'props' => ['kind' => $kind, 'fill' => $fill, 'text' => $text, 'fs' => 26, 'bold' => true, 'align' => 'center']];
    }
}
