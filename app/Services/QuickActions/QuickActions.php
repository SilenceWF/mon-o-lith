<?php

namespace App\Services\QuickActions;

use App\Models\Board;
use App\Models\Reminder;
use App\Models\Room;
use App\Models\Todo;
use App\Models\User;
use App\Services\Boards\BoardAccess;
use App\Services\Boards\Boards;
use App\Services\Rooms\Availability;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use App\Support\Styles;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Things you can do straight from the ⌘K box, by typing a sentence:
 *
 *   todo call Maria tomorrow            reminder or remind me to … in 2h        room tomorrow 14:00-15:00
 *   new board Q1 planning               take laptop / return laptop             dark · pastel · el
 *
 * The browser asks what a typed line would do (suggest) and, when the person confirms one, asks the server to do it (run).
 * Both read the line again on the server: the browser never says what to create, only which suggestion it picked.
 * Words may be English or Greek, in any case and with or without Greek accents (see When).
 */
class QuickActions
{
    public const MAX_TODOS = 500;

    public const MAX_REMINDERS = 200;

    /** @var array<string, string[]> action id => phrases that start it (folded) */
    private const PHRASES = [
        'todo' => ['to-do', 'todo', 'task', 'να κανω', 'εργασια'],
        'remind' => ['remind me to', 'remind me', 'reminder', 'remind', 'θυμισε μου να', 'θυμισε μου', 'υπενθυμισε μου να', 'υπενθυμισε μου', 'υπενθυμιση', 'υπενθυμισε', 'θυμισε'],
        'book' => ['book a room', 'book room', 'reserve', 'book', 'κλεισε αιθουσα', 'κλεισε', 'κανε κρατηση', 'κρατηση'],
        'visitor' => ['expect visitor', 'expect a visitor', 'visitor', 'guest', 'περιμενω επισκεπτη', 'επισκεπτησ', 'επισκεπτη'],
        'room' => ['find a room', 'find room', 'free room', 'rooms', 'room', 'βρεσ αιθουσα', 'βρες αιθουσα', 'ελευθερη αιθουσα', 'αιθουσα'],
        'board' => ['new board', 'create board', 'board', 'νεοσ πινακασ', 'νεος πινακας', 'πινακασ', 'πινακας'],
        'take' => ['take', 'borrow', 'check out', 'παρε', 'δανεισμοσ', 'δανειστε'],
        'return' => ['return', 'give back', 'check in', 'επιστροφη', 'επιστρεψε'],
    ];

    /** Whole words that switch a setting: setting => [folded word => value] */
    private const SWITCHES = [
        'theme' => ['dark' => 'dark', 'dark mode' => 'dark', 'σκουρο' => 'dark', 'σκουρο θεμα' => 'dark', 'light' => 'light', 'light mode' => 'light', 'φωτεινο' => 'light', 'φωτεινο θεμα' => 'light', 'system theme' => 'system', 'θεμα συστηματοσ' => 'system'],
        'locale' => ['english' => 'en', 'αγγλικα' => 'en', 'ελληνικα' => 'el', 'greek' => 'el', 'language english' => 'en', 'language greek' => 'el', 'γλωσσα ελληνικα' => 'el', 'γλωσσα αγγλικα' => 'en'],
    ];

    public function __construct(private Boards $boards, private BoardAccess $access, private Styles $styles, private Bookings $bookings, private Availability $availability, private Visitors $visitors) {}

    /**
     * What the browser needs to decide whether a typed line is worth asking about (so ordinary searching costs no request).
     *
     * @return array{words: string[], exact: string[]}
     */
    public function triggers(): array
    {
        $words = [];
        foreach (self::PHRASES as $phrases) {
            foreach ($phrases as $phrase) {
                $words[] = explode(' ', When::fold($phrase))[0];
            }
        }
        $exact = [];
        foreach (self::SWITCHES as $map) {
            array_push($exact, ...array_keys($map));
        }
        foreach (Styles::KEYS as $key) {
            array_push($exact, $key, "style $key", "στυλ $key");
        }
        $exact[] = 'liquid glass';
        foreach (ui_locales() as $locale) {
            array_push($exact, "language $locale", "lang $locale", "γλωσσα $locale");
        }

        return ['words' => array_values(array_unique($words)), 'exact' => array_values(array_unique($exact))];
    }

    /**
     * What this line would do, most likely first. Empty when it is just a search.
     *
     * @return array<int, array{id: string, label: string, hint: string, icon: string, run: bool, url: ?string}>
     */
    public function suggest(User $user, string $line): array
    {
        return array_values(array_map(fn (array $a) => array_diff_key($a, ['do' => 1]), $this->plan($user, $line)));
    }

    /**
     * Do what the person picked. The line is read again here; $id only says which of its readings was chosen.
     *
     * @return array{message: string, url: ?string, reload: bool}
     *
     * @throws InvalidArgumentException when it cannot be done (the message is for the person)
     */
    public function run(User $user, string $line, string $id): array
    {
        foreach ($this->plan($user, $line) as $action) {
            if ($action['id'] === $id) {
                if (! $action['run']) {
                    throw new InvalidArgumentException($action['hint']);
                }

                return $action['do']();
            }
        }

        throw new InvalidArgumentException(__('ui.quick.unknown'));
    }

    // ── Reading the line ────────────────────────────────────────────────────────────────────────

    /** @return array<int, array<string, mixed>> */
    private function plan(User $user, string $line): array
    {
        $line = trim(preg_replace('/\s+/u', ' ', $line));
        if ($line === '' || mb_strlen($line) > 300 || ! $user->is_active) {
            return [];
        }
        $folded = When::fold($line);
        $now = Zone::now();
        $out = [];

        foreach (self::PHRASES as $kind => $phrases) {
            foreach ($phrases as $phrase) {
                $phrase = When::fold($phrase);
                if ($folded !== $phrase && str_starts_with($folded, $phrase.' ')) {
                    $rest = trim(mb_substr($line, mb_strlen($phrase)));
                    if ($rest !== '' && ($action = $this->{'read'.ucfirst($kind)}($user, $rest, $now))) {
                        array_is_list($action) ? array_push($out, ...$action) : $out[] = $action;
                    }
                    break 2; // the longest phrase of the first kind that matches
                }
            }
        }

        foreach ($this->readSwitches($user, $folded) as $action) {
            $out[] = $action;
        }

        return $out;
    }

    private function readTodo(User $user, string $rest, CarbonImmutable $now): ?array
    {
        if (! $user->can('planner.use')) {
            return null;
        }
        $w = When::parse($rest, $now);
        $title = Str::limit($w['text'], 160, '');
        if ($title === '') {
            return null;
        }
        $due = $w['date'];

        return [
            'id' => 'todo', 'icon' => 'bx-check-square', 'run' => true, 'url' => null,
            'label' => __('ui.quick.todo', ['title' => $title]),
            'hint' => $due ? __('ui.quick.due', ['day' => $this->day($due, $now)]) : __('ui.quick.no_due'),
            'do' => function () use ($user, $title, $due) {
                if (Todo::of($user)->open()->count() >= self::MAX_TODOS) {
                    throw new InvalidArgumentException(__('planner.todos.limit', ['max' => self::MAX_TODOS]));
                }
                Todo::create(['user_id' => $user->id, 'title' => $title, 'due_on' => $due]);

                return ['message' => __('ui.quick.todo_done', ['title' => $title]), 'url' => null, 'reload' => false];
            },
        ];
    }

    private function readRemind(User $user, string $rest, CarbonImmutable $now): ?array
    {
        if (! $user->can('planner.use')) {
            return null;
        }
        $w = When::parse($rest, $now);
        $title = Str::limit($w['text'], 160, '');
        if ($title === '') {
            return null;
        }
        $at = $this->reminderTime($w, $now);
        $base = ['id' => 'remind', 'icon' => 'bx-bell', 'url' => null, 'label' => __('ui.quick.remind', ['title' => $title])];
        if (! $at) {
            return $base + ['run' => false, 'hint' => __('ui.quick.needs_when'), 'do' => fn () => []];
        }

        return $base + [
            'run' => true,
            'hint' => $this->day($at->format('Y-m-d'), $now).' · '.$at->format('H:i'),
            'do' => function () use ($user, $title, $at) {
                if (Reminder::of($user)->coming()->count() >= self::MAX_REMINDERS) {
                    throw new InvalidArgumentException(__('planner.reminders.limit', ['max' => self::MAX_REMINDERS]));
                }
                Reminder::create(['user_id' => $user->id, 'title' => $title, 'remind_at' => $at->utc(), 'send_email' => false]);

                return ['message' => __('ui.quick.remind_done', ['title' => $title, 'when' => $at->format('d/m H:i')]), 'url' => null, 'reload' => false];
            },
        ];
    }

    /** A reminder needs a moment. A time alone means the next time that clock shows; a day alone means nine in the morning. */
    private function reminderTime(array $w, CarbonImmutable $now): ?CarbonImmutable
    {
        if ($w['date'] === null && $w['time'] === null) {
            return null;
        }
        $date = $w['date'];
        $time = $w['time'] ?? '09:00';
        if ($date === null) {
            $date = $now->format('Y-m-d');
            $candidate = CarbonImmutable::createFromFormat('Y-m-d H:i', "$date $time", Zone::tz());
            if ($candidate->lte($now)) {
                $date = $now->addDay()->format('Y-m-d');
            }
        }
        $at = CarbonImmutable::createFromFormat('Y-m-d H:i', "$date $time", Zone::tz());

        return $at->gt($now) && $at->lt($now->addYears(5)) ? $at : null;
    }

    private function readRoom(User $user, string $rest, CarbonImmutable $now): ?array
    {
        $w = When::parse($rest, $now, true);
        if ($w['date'] === null && $w['time'] === null) {
            return null; // "room 12" is a search, not a question about when
        }
        // The room search offers half hours between 06:00 and 22:00: round outwards (a room free for the longer span is free for yours).
        $start = $end = null;
        if ($w['time']) {
            $from = Zone::minutes($w['time']);
            $to = $w['until'] ? Zone::minutes($w['until']) : $from + 60;
            $start = max(6 * 60, intdiv($from, 30) * 30);
            $end = min(22 * 60, (int) (ceil($to / 30) * 30));
            if ($end <= $start) {
                $start = max(6 * 60, $end - 30);
                $end = $start + 30;
            }
            [$start, $end] = [Zone::hhmm($start), Zone::hhmm($end)];
        }
        $query = array_filter(['date' => $w['date'] ?? $now->format('Y-m-d'), 'start' => $start, 'end' => $end]);
        $when = $this->day($query['date'], $now).($start ? ' · '.$start.'–'.$end : '');

        return [
            'id' => 'room', 'icon' => 'bx-door-open', 'run' => true, 'label' => __('ui.quick.room'), 'hint' => $when,
            'url' => route('rooms.find', $query),
            'do' => fn () => ['message' => '', 'url' => route('rooms.find', $query), 'reload' => false],
        ];
    }

    private function readBoard(User $user, string $rest, CarbonImmutable $now): ?array
    {
        $title = Str::limit($rest, 120, '');
        if ($title === '' || ! $this->access->canCreate($user, Board::PERSONAL)) {
            return null;
        }

        return [
            'id' => 'board', 'icon' => 'bx-shape-square', 'run' => true, 'url' => null,
            'label' => __('ui.quick.board', ['title' => $title]), 'hint' => __('ui.quick.board_hint'),
            'do' => function () use ($user, $title) {
                $board = $this->boards->create($user, ['title' => $title, 'scope' => Board::PERSONAL]);

                return ['message' => '', 'url' => route('boards.show', $board), 'reload' => false];
            },
        ];
    }

    private function readTake(User $user, string $rest, CarbonImmutable $now): ?array
    {
        return $this->equipment($user, $rest, 'take');
    }

    private function readReturn(User $user, string $rest, CarbonImmutable $now): ?array
    {
        return $this->equipment($user, $rest, 'return');
    }

    private function equipment(User $user, string $rest, string $kind): ?array
    {
        if (! $user->can('assets.view')) {
            return null;
        }
        $term = Str::limit($rest, 80, '');
        $url = route('assets.index', ['q' => $term]);

        return [
            'id' => $kind, 'icon' => $kind === 'take' ? 'bx-log-out' : 'bx-log-in', 'run' => true, 'url' => $url,
            'label' => __("ui.quick.$kind", ['name' => $term]), 'hint' => __('ui.quick.equipment_hint'),
            'do' => fn () => ['message' => '', 'url' => $url, 'reload' => false],
        ];
    }

    // ── Booking a room, expecting a visitor ───────────────────────────────────────────────────

    /**
     * "book 0A tomorrow 10-11 budget review": the room is found by what is typed (any word of its name, key or area), the rest
     * of the words are the title. With no room that fits it offers the free-room search for that time instead.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function readBook(User $user, string $rest, CarbonImmutable $now): ?array
    {
        $w = When::parse($rest, $now, true);
        $rooms = Room::active()->with('area:id,name')->orderBy('area_id')->orderBy('sort_order')->get()->filter(fn (Room $r) => $this->bookings->canBook($user, $r))->values();
        if ($rooms->isEmpty()) {
            return null;
        }
        [$picked, $title] = $this->pickRooms($rooms, $w['text']);
        $find = fn () => $this->readRoom($user, $rest, $now);
        if ($picked === []) {
            return ($fallback = $find()) ? [$fallback] : null;
        }

        $window = $this->bookingWindow($w, $now);
        $out = [];
        foreach (array_slice($picked, 0, 3) as $room) {
            $name = $title !== '' ? $title : __('ui.quick.meeting');
            $base = ['id' => "book:{$room->id}", 'icon' => 'bx-calendar-plus', 'url' => null, 'label' => __('ui.quick.book', ['room' => $room->label(), 'title' => $name])];
            if (! $window) {
                $out[] = $base + ['run' => false, 'hint' => __('ui.quick.book_needs_when'), 'do' => fn () => []];

                continue;
            }
            [$date, $start, $end] = $window;
            $when = $this->day($date, $now).' · '.$start.'–'.$end;
            $startUtc = Zone::utc($date, $start);
            $free = $this->availability->free($startUtc, Zone::utc($date, $end), null, [], null, $user)->contains('id', $room->id);
            if (! $free) {
                $out[] = $base + ['run' => false, 'hint' => $when.' · '.__('ui.quick.book_taken'), 'do' => fn () => []];

                continue;
            }
            $needsApproval = $room->requires_approval && ! $user->can('rooms.approve', $room);
            $out[] = $base + [
                'run' => true, 'hint' => $when.($needsApproval ? ' · '.__('ui.quick.book_approval') : ''),
                'do' => function () use ($user, $room, $name, $date, $start, $end, $needsApproval, $when) {
                    try {
                        $this->bookings->create($user, ['room_id' => $room->id, 'title' => $name, 'date' => $date, 'start' => $start, 'end' => $end]);
                    } catch (BookingException $e) {
                        throw new InvalidArgumentException(implode(' ', $e->messages));
                    } catch (AuthorizationException $e) {
                        throw new InvalidArgumentException($e->getMessage());
                    }

                    return ['message' => __($needsApproval ? 'ui.quick.book_requested' : 'ui.quick.book_done', ['room' => $room->label(), 'when' => $when]), 'url' => null, 'reload' => false];
                },
            ];
        }
        if (count($out) === 1 && ! $out[0]['run'] && $window && ($fallback = $find())) {
            $out[] = $fallback; // that room is taken then: here is how to find one that is not
        }

        return $out;
    }

    /** @return array{0: string, 1: string, 2: string}|null date, start, end: a time in the future is needed */
    private function bookingWindow(array $w, CarbonImmutable $now): ?array
    {
        if ($w['time'] === null) {
            return null;
        }
        $date = $w['date'];
        if ($date === null) {
            $date = $now->format('Y-m-d');
            if (CarbonImmutable::createFromFormat('Y-m-d H:i', "$date {$w['time']}", Zone::tz())->lte($now)) {
                $date = $now->addDay()->format('Y-m-d');
            }
        }
        if (CarbonImmutable::createFromFormat('Y-m-d H:i', "$date {$w['time']}", Zone::tz())->lte($now)) {
            return null;
        }
        $end = $w['until'] ?? Zone::hhmm(min(1439, Zone::minutes($w['time']) + 60));

        return $end > $w['time'] ? [$date, $w['time'], $end] : null;
    }

    /**
     * Which room was meant. A typed word matches a room when it is, or starts, a word of its name, key or area; words that fit
     * nearly every room ("room") say nothing. The words that did not name a room are the title.
     *
     * @return array{0: Room[], 1: string} the rooms that fit best (more than one when it cannot be told), and the title
     */
    private function pickRooms($rooms, string $text): array
    {
        $tokens = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = $rooms->mapWithKeys(fn (Room $r) => [$r->id => array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', When::fold($r->label().' '.$r->key.' '.$r->area?->label())) ?: []))]);
        $fits = fn (string $t, array $roomWords) => collect($roomWords)->contains(fn ($word) => $word === $t || (mb_strlen($t) >= 3 && str_starts_with($word, $t)));

        $useful = [];
        foreach ($tokens as $i => $token) {
            $t = When::fold($token);
            $matching = $words->filter(fn ($rw) => $fits($t, $rw))->count();
            if ($matching > 0 && ! ($rooms->count() > 2 && $matching / $rooms->count() >= 0.6)) {
                $useful[$i] = $t;
            }
        }
        if ($useful === []) {
            return [[], trim($text)];
        }
        $scores = $rooms->mapWithKeys(fn (Room $r) => [$r->id => collect($useful)->filter(fn ($t) => $fits($t, $words[$r->id]))->sum(fn ($t) => mb_strlen($t))]);
        $best = $scores->max();
        $winners = $rooms->filter(fn (Room $r) => $scores[$r->id] === $best)->values()->all();
        $used = collect($useful)->filter(fn ($t) => collect($winners)->contains(fn (Room $r) => $fits($t, $words[$r->id])))->keys()->all();
        $title = collect($tokens)->reject(fn ($t, $i) => in_array($i, $used, true))->implode(' ');

        return [$winners, trim($title)];
    }

    /** "visitor Maria Papadopoulou from ACME tomorrow 10:00": the person, their company (after "from", "@" or a comma), when. */
    private function readVisitor(User $user, string $rest, CarbonImmutable $now): ?array
    {
        if (! $this->visitors->canUse($user)) {
            return null;
        }
        $w = When::parse($rest, $now, true);
        $parts = preg_split('/\s+(?:from|@|από|απο)\s+|\s*,\s*|\s+-\s+/iu', $w['text'], 2) ?: [];
        $name = trim($parts[0] ?? '');
        $company = trim($parts[1] ?? '');
        if ($company === '') {
            $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($words) >= 3) { // "Maria Papadopoulou ACME Ltd": two words are the person, the rest the company
                $name = implode(' ', array_slice($words, 0, 2));
                $company = implode(' ', array_slice($words, 2));
            }
        }
        $name = Str::limit($name, 160, '');
        if ($name === '') {
            return null;
        }
        $date = $w['date'] ?? $now->format('Y-m-d');
        $time = $w['time'];

        return [
            'id' => 'visitor', 'icon' => 'bx-id-card', 'run' => true, 'url' => null,
            'label' => __('ui.quick.visitor', ['name' => $name.($company !== '' ? ' · '.Str::limit($company, 60, '') : '')]),
            'hint' => $this->day($date, $now).($time ? ' · '.$time : ''),
            'do' => function () use ($user, $name, $company, $date, $time) {
                try {
                    $this->visitors->register($user, ['name' => $name, 'company' => $company !== '' ? $company : null, 'expected_on' => $date, 'expected_time' => $time]);
                } catch (ValidationException $e) {
                    throw new InvalidArgumentException((string) collect($e->errors())->flatten()->first());
                }

                return ['message' => __('ui.quick.visitor_done', ['name' => $name]), 'url' => null, 'reload' => false];
            },
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function readSwitches(User $user, string $folded): array
    {
        $out = [];
        $theme = self::SWITCHES['theme'][$folded] ?? self::SWITCHES['theme'][preg_replace('/^(theme|θεμα) /u', '', $folded)] ?? null;
        if ($theme) {
            $out[] = [
                'id' => "theme:$theme", 'icon' => $theme === 'dark' ? 'bx-moon' : ($theme === 'light' ? 'bx-sun' : 'bx-desktop'), 'run' => true, 'url' => null,
                'label' => __('ui.quick.theme.'.$theme), 'hint' => __('ui.quick.setting'),
                'do' => function () use ($user, $theme) {
                    $user->forceFill(['theme' => $theme])->save();

                    return ['message' => '', 'url' => null, 'reload' => true];
                },
            ];
        }

        $code = preg_match('/^(?:language|lang|γλωσσα) (\S{2,5})$/u', $folded, $m) ? $m[1] : null;
        $locale = self::SWITCHES['locale'][$folded] ?? $code;
        if ($locale && in_array($locale, ui_locales(), true)) {
            $out[] = [
                'id' => "locale:$locale", 'icon' => 'bx-globe', 'run' => true, 'url' => null,
                'label' => __('ui.quick.locale', ['name' => $this->languageName($locale)]), 'hint' => __('ui.quick.setting'),
                'do' => function () use ($user, $locale) {
                    session()->put('locale', $locale);
                    $user->forceFill(['locale' => $locale])->save();

                    return ['message' => '', 'url' => null, 'reload' => true];
                },
            ];
        }

        $styleWord = trim(preg_replace('/^(style|στυλ) /u', '', $folded));
        $styleWord = $styleWord === 'liquid glass' ? 'glass' : $styleWord;
        if ($this->styles->isKnown($styleWord)) {
            $out[] = [
                'id' => "style:$styleWord", 'icon' => 'bx-palette', 'run' => true, 'url' => null,
                'label' => __('ui.quick.style', ['name' => __("appearance.styles.$styleWord.name")]), 'hint' => __('ui.quick.setting'),
                'do' => function () use ($user, $styleWord) {
                    $this->styles->select($user, $styleWord);

                    return ['message' => '', 'url' => null, 'reload' => true];
                },
            ];
        }

        return $out;
    }

    private function languageName(string $locale): string
    {
        return match ($locale) {
            'el' => 'Ελληνικά',
            'en' => 'English',
            default => strtoupper($locale),
        };
    }

    /** "today", "tomorrow", otherwise "Mon 21 Dec". */
    private function day(string $date, CarbonImmutable $now): string
    {
        $d = CarbonImmutable::createFromFormat('Y-m-d', $date, Zone::tz())->startOfDay();
        $diff = (int) $now->startOfDay()->diffInDays($d, false);

        return match (true) {
            $diff === 0 => __('ui.quick.today'),
            $diff === 1 => __('ui.quick.tomorrow'),
            default => $d->locale(app()->getLocale())->isoFormat('ddd D MMM'),
        };
    }
}
