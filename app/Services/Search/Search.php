<?php

namespace App\Services\Search;

use App\Models\Asset;
use App\Models\Board;
use App\Models\Department;
use App\Models\Reminder;
use App\Models\Room;
use App\Models\Todo;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Assets\Equipment;
use App\Services\Boards\BoardAccess;
use App\Services\QuickActions\When;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * "Find it" for the ⌘K box: colleagues, rooms, equipment, boards, visitors and the person's own to-dos and reminders. Each
 * group is only searched for people who may see it, and only what they may see comes back. Matching ignores capitals and
 * Greek accents, and every word typed has to be found (in any order), so "maria log" finds "Μαρία Νικολάου, Logistics".
 */
class Search
{
    public const PER_GROUP = 5;

    public const MIN_LENGTH = 2;

    /**
     * @return array<int, array{group: string, label: string, hint: string, icon: string, url: string}>
     */
    public function find(User $user, string $query): array
    {
        $terms = $this->terms($query);
        if ($terms === [] || ! $user->is_active) {
            return [];
        }

        return array_merge(
            $this->people($user, $terms),
            $this->rooms($terms),
            $this->equipment($user, $terms),
            $this->boards($user, $terms),
            $this->visitors($user, $terms),
            $this->planner($user, $terms),
        );
    }

    /** @return string[] */
    public function terms(string $query): array
    {
        $words = preg_split('/\s+/u', When::fold(trim($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter(array_map(fn ($w) => mb_substr($w, 0, 40), $words), fn ($w) => mb_strlen($w) >= 1));
        if (array_sum(array_map('mb_strlen', $words)) < self::MIN_LENGTH) {
            return [];
        }

        return array_slice($words, 0, 5);
    }

    /** Does the text contain every typed word? */
    private function matches(string $haystack, array $terms): bool
    {
        $h = When::fold($haystack);
        foreach ($terms as $t) {
            if (! str_contains($h, $t)) {
                return false;
            }
        }

        return true;
    }

    /** Best first: the first word starts the name, then a name word starts with it, then the rest. */
    private function rank(string $name, array $terms): int
    {
        $n = When::fold($name);

        return str_starts_with($n, $terms[0]) ? 0 : (str_contains(' '.$n, ' '.$terms[0]) ? 1 : 2);
    }

    /** @param  Collection<int, array{name: string, row: array}>  $rows */
    private function best(Collection $rows, array $terms): Collection
    {
        return $rows->sortBy(fn ($r) => [$this->rank($r['name'], $terms), $r['name']])->take(self::PER_GROUP)->values();
    }

    // ── Colleagues ────────────────────────────────────────────────────────────────────────────

    private function people(User $user, array $terms): array
    {
        if (! $user->can('directory.browse')) {
            return [];
        }
        // Kept for a minute, and renewed at once when somebody is added or changed.
        $stamp = md5(User::count().'|'.User::max('updated_at').'|'.Department::max('updated_at'));
        $everyone = Cache::remember('search:people:'.$stamp, 60, function () {
            $departments = Department::all()->keyBy('id');
            $users = User::where('is_active', true)->with('departments:id')->get(['id', 'name', 'email', 'job_title']);

            return $users->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'job' => (string) $u->job_title,
                'departments' => $u->departments->map(fn ($d) => $departments[$d->id]->label())->filter()->implode(', '),
            ])->all();
        });

        $found = collect($everyone)->filter(fn ($p) => $this->matches($p['name'].' '.$p['job'].' '.$p['departments'].' '.$p['email'], $terms))
            ->map(fn ($p) => ['name' => $p['name'], 'row' => $p]);

        return $this->best($found, $terms)->map(fn ($r) => [
            'group' => 'people', 'label' => $r['name'], 'icon' => 'bx-user',
            'hint' => collect([$r['row']['job'], $r['row']['departments']])->filter()->implode(' · ') ?: __('search.groups.people'),
            'url' => route('people.index', ['q' => $r['name']]),
        ])->all();
    }

    // ── Rooms ─────────────────────────────────────────────────────────────────────────────────

    private function rooms(array $terms): array
    {
        $found = Room::active()->with('area:id,name')->get()->filter(fn (Room $r) => $this->matches($r->label().' '.$r->area?->label(), $terms))
            ->map(fn (Room $r) => ['name' => $r->label(), 'row' => $r]);

        return $this->best($found, $terms)->map(fn ($r) => [
            'group' => 'rooms', 'label' => $r['name'], 'icon' => 'bx-door-open',
            'hint' => __('search.groups.room').' · '.__('rooms.calendar.people', ['count' => $r['row']->capacity]),
            'url' => route('rooms.index', ['room' => $r['row']->id]),
        ])->all();
    }

    // ── Equipment and vehicles ───────────────────────────────────────────────────────────────

    private function equipment(User $user, array $terms): array
    {
        if (! app(Equipment::class)->canView($user)) {
            return [];
        }
        $found = Asset::active()->with(['openLoan.holder:id,name', 'category'])->get()
            ->filter(fn (Asset $a) => $this->matches($a->name.' '.$a->tag.' '.$a->code.' '.$a->category?->label(), $terms))
            ->map(fn (Asset $a) => ['name' => $a->name, 'row' => $a]);

        return $this->best($found, $terms)->map(function ($r) {
            /** @var Asset $a */
            $a = $r['row'];
            $state = match (true) {
                $a->isOutOfService() => __('assets.state.out'),
                (bool) $a->openLoan => __('assets.manage.with', ['name' => $a->openLoan->holder?->name ?? '—']),
                default => __('assets.state.available'),
            };

            return [
                'group' => 'equipment', 'label' => $a->name.($a->tag ? ' · '.$a->tag : ''), 'icon' => $a->category?->icon ?? 'bx-laptop',
                'hint' => $state, 'url' => route('assets.index', ['q' => $a->tag ?: $a->name]),
            ];
        })->all();
    }

    // ── Boards ────────────────────────────────────────────────────────────────────────────────

    private function boards(User $user, array $terms): array
    {
        if (! $user->hasPermission('boards.view')) {
            return [];
        }
        $found = app(BoardAccess::class)->visibleTo($user)->active()->orderByDesc('updated_at')->limit(500)->get(['id', 'title', 'scope', 'description'])
            ->filter(fn (Board $b) => $this->matches($b->title.' '.$b->description, $terms))
            ->map(fn (Board $b) => ['name' => $b->title, 'row' => $b]);

        return $this->best($found, $terms)->map(fn ($r) => [
            'group' => 'boards', 'label' => $r['name'], 'icon' => 'bx-customize',
            'hint' => __('search.groups.board').' · '.__('boards.scopes.'.$r['row']->scope),
            'url' => route('boards.show', $r['row']),
        ])->all();
    }

    // ── Visitors ──────────────────────────────────────────────────────────────────────────────

    private function visitors(User $user, array $terms): array
    {
        $service = app(Visitors::class);
        if (! $service->canUse($user)) {
            return [];
        }
        $today = Zone::now()->format('Y-m-d');
        $query = Visitor::live()->whereDate('expected_on', '>=', Zone::now()->subDays(7)->format('Y-m-d'))->orderBy('expected_on')->limit(300);
        $desk = $service->isFrontDesk($user);
        if (! $desk) {
            $query->hostedBy($user);
        }
        $found = $query->get()->groupBy(fn (Visitor $v) => $v->pass_id ?? 'v'.$v->id)->map(fn ($days) => Visitor::pick($days, $today))
            ->filter(fn (Visitor $v) => $this->matches($v->name.' '.$v->company, $terms))->map(fn (Visitor $v) => ['name' => $v->name, 'row' => $v])->values();

        return $this->best($found, $terms)->map(function ($r) use ($desk, $today) {
            $v = $r['row'];
            $day = $v->expected_on->format('Y-m-d');

            return [
                'group' => 'visitors', 'label' => $r['name'].($v->company ? ' · '.$v->company : ''), 'icon' => 'bx-id-card',
                'hint' => __('search.groups.visitor').' · '.($day === $today ? __('ui.quick.today') : $v->expected_on->format('d/m')).($v->expected_time ? ' '.$v->expected_time : ''),
                'url' => $desk ? route('visitors.desk', ['day' => $day]) : route('visitors.index'),
            ];
        })->all();
    }

    // ── The person's own to-dos and reminders ────────────────────────────────────────────────

    private function planner(User $user, array $terms): array
    {
        if (! $user->can('planner.use')) {
            return [];
        }
        $todos = Todo::of($user)->open()->orderByRaw('due_on is null, due_on')->limit(300)->get(['id', 'title', 'due_on'])
            ->filter(fn (Todo $t) => $this->matches($t->title, $terms))
            ->map(fn (Todo $t) => ['name' => $t->title, 'row' => ['icon' => 'bx-check-square', 'url' => route('planner.todos'), 'hint' => __('search.groups.todo').($t->due_on ? ' · '.$t->due_on->format('d/m') : '')]]);
        $reminders = Reminder::of($user)->coming()->orderBy('remind_at')->limit(300)->get(['id', 'title', 'remind_at'])
            ->filter(fn (Reminder $r) => $this->matches($r->title, $terms))
            ->map(fn (Reminder $r) => ['name' => $r->title, 'row' => ['icon' => 'bx-bell', 'url' => route('planner.reminders'), 'hint' => __('search.groups.reminder').' · '.local_dt($r->remind_at, 'd/m H:i')]]);

        return $this->best($todos->concat($reminders), $terms)->map(fn ($r) => [
            'group' => 'planner', 'label' => $r['name'], 'icon' => $r['row']['icon'], 'hint' => $r['row']['hint'], 'url' => $r['row']['url'],
        ])->all();
    }
}
