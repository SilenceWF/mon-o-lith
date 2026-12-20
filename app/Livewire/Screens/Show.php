<?php

namespace App\Livewire\Screens;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Board;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Screen;
use App\Services\Boards\BoardPreview;
use App\Services\Rooms\Availability;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A wall display (digital signage). Reached through a signed link that also carries the screen's secret (Screen::displayUrl()),
 * checked again on every refresh, so a link that was handed out can be revoked. Needs no sign-in, which is why it shows only
 * what is safe on a wall: free or busy (meeting titles only when the screen and the room both allow it), the company-wide
 * boards, how many pieces of equipment are free, and the names and companies of today's visitors (never who they visit). The slides are all drawn at once and turned by the browser, so only
 * one request every half minute is made, however many slides there are.
 */
#[Layout('livewire.screens.layout')]
class Show extends Component
{
    public const REFRESH_SECONDS = 30;

    #[Locked]
    public int $screenId = 0;

    /** The secret from the link (locked: the browser cannot change it). */
    #[Locked]
    public string $key = '';

    /** @param  string|null  $k  the secret; it comes from the link's query string (a test passes it directly) */
    public function mount(Screen $screen, ?string $k = null): void
    {
        $key = (string) ($k ?? request()->query('k'));
        abort_unless($screen->is_active && hash_equals((string) $screen->secret, $key), 403);
        $this->screenId = $screen->id;
        $this->key = $key;
        $this->language($screen);
    }

    public function render(Availability $availability)
    {
        $screen = Screen::find($this->screenId);
        if (! $screen || ! $screen->is_active || ! hash_equals((string) $screen->secret, $this->key)) {
            return view('livewire.screens.show', ['screen' => null, 'slides' => []]);
        }
        $this->language($screen);

        $slides = [];
        $rooms = in_array('rooms_now', $screen->slideKeys(), true) || in_array('rooms_today', $screen->slideKeys(), true)
            ? $this->rooms($screen) : collect();
        $statuses = $rooms->isEmpty() ? [] : $availability->statuses($rooms);

        foreach ($screen->slideKeys() as $slide) {
            $data = match ($slide) {
                'rooms_now' => $rooms->isEmpty() ? null : ['rooms' => $rooms->take(12), 'statuses' => $statuses, 'titles' => $screen->show_titles ? $this->currentTitles($rooms) : []],
                'rooms_today' => $rooms->isEmpty() ? null : ['rooms' => $rooms->take(8), 'statuses' => $statuses, 'strips' => $rooms->take(8)->mapWithKeys(fn (Room $r) => [$r->id => $availability->dayStrip($r)])->all()],
                'announcements' => $this->announcements(),
                'equipment' => $this->equipment(),
                'visitors' => ($list = app(Visitors::class)->welcomeList()) ? ['visitors' => $list] : null,
                default => null,
            };
            if ($data) { // a slide with nothing to show is skipped, not shown empty
                $slides[] = ['key' => $slide, 'data' => $data];
            }
        }

        return view('livewire.screens.show', ['screen' => $screen, 'slides' => $slides, 'tz' => Zone::tz(), 'refresh' => self::REFRESH_SECONDS, 'updated' => Zone::now()->format('H:i')]);
    }

    private function language(Screen $screen): void
    {
        $locale = $screen->locale ?: (string) setting('default_locale', config('app.locale'));
        if (in_array($locale, ui_locales(), true)) {
            app()->setLocale($locale);
        }
    }

    private function rooms(Screen $screen)
    {
        return Room::active()->when($screen->area_id, fn ($q) => $q->where('area_id', $screen->area_id))
            ->with('area:id,name')->orderBy('area_id')->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return array<int, string> room id => the title of the meeting in it right now, only for rooms that allow titles */
    private function currentTitles($rooms): array
    {
        $now = now();
        $allowed = $rooms->filter(fn (Room $r) => $r->display_titles)->pluck('id');

        return Booking::whereIn('room_id', $allowed)->holding()->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
            ->orderBy('starts_at')->get(['room_id', 'title'])->mapWithKeys(fn ($b) => [$b->room_id => (string) $b->title])->all();
    }

    /** The company-wide boards: pinned first, then the most recently changed. Only what everyone in the company may see anyway. */
    private function announcements(): ?array
    {
        $boards = Board::active()->where('scope', Board::EVERYONE)->where('rev', '>', 0)->orderByDesc('pinned')->orderByDesc('updated_at')->limit(3)
            ->get(['id', 'title', 'description', 'pinned', 'rev', 'updated_at']);
        if ($boards->isEmpty()) {
            return null;
        }
        $preview = app(BoardPreview::class);

        return ['boards' => $boards->map(fn (Board $b) => ['title' => $b->title, 'description' => $b->description, 'pinned' => $b->pinned, 'svg' => $preview->svg($b)])->all()];
    }

    private function equipment(): ?array
    {
        $assets = Asset::active()->with('openLoan')->get();
        $rows = AssetCategory::orderBy('sort_order')->orderBy('id')->get()->map(function (AssetCategory $c) use ($assets) {
            $mine = $assets->where('category_id', $c->id);

            return ['name' => $c->label(), 'icon' => $c->icon, 'total' => $mine->count(), 'free' => $mine->filter(fn ($a) => ! $a->openLoan && ! $a->isOutOfService())->count()];
        })->filter(fn ($r) => $r['total'] > 0)->values()->all();

        return $rows ? ['rows' => $rows] : null;
    }
}
