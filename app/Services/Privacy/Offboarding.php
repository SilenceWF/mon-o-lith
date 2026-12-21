<?php

namespace App\Services\Privacy;

use App\Models\AssetLoan;
use App\Models\Board;
use App\Models\Booking;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Rooms\Zone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * What a person who leaves still holds in the Hub, so that someone can hand it over before the person is anonymised:
 * equipment still on loan, visitors they have announced, room bookings still to come, shared boards they own.
 * (Their private to-dos, reminders, devices and personal boards are deleted with them; nothing to hand over.)
 */
class Offboarding
{
    /** Longest list of names shown for one item. */
    private const NAMES = 4;

    /**
     * @return array<int, array{key: string, count: int, names: string[], todo: bool, url: ?string}> items that exist, most urgent first
     */
    public function for(User $user): array
    {
        return $this->forMany(collect([$user]))[$user->id];
    }

    /**
     * @param  Collection<int, User>  $users
     * @return array<int, array<int, array{key: string, count: int, names: string[], todo: bool, url: ?string}>> by user id
     */
    public function forMany(Collection $users): array
    {
        $ids = $users->pluck('id')->all();
        $out = array_fill_keys($ids, []);
        if ($ids === []) {
            return $out;
        }

        $loans = AssetLoan::open()->whereIn('user_id', $ids)->with('asset:id,name')->get()->groupBy('user_id');
        $visitors = Visitor::live()->whereIn('host_id', $ids)->whereNull('arrived_at')->whereDate('expected_on', '>=', Zone::now()->format('Y-m-d'))->get(['id', 'host_id', 'name', 'company', 'pass_id'])->groupBy('host_id')->map(fn ($rows) => $rows->unique(fn ($v) => $v->pass_id ?? 'v'.$v->id)->values());
        $bookings = Booking::holding()->whereIn('user_id', $ids)->where('starts_at', '>', now())->get(['id', 'user_id', 'title', 'starts_at'])->groupBy('user_id');
        $boards = Board::active()->whereIn('owner_id', $ids)->where('scope', '!=', Board::PERSONAL)->get(['id', 'owner_id', 'title'])->groupBy('owner_id');

        foreach ($ids as $id) {
            $items = [];
            if ($list = $loans->get($id)) {
                $items[] = $this->item('equipment', $list->map(fn ($l) => (string) $l->asset?->name)->filter()->all(), $list->count(), true, 'assets.index');
            }
            if ($list = $visitors->get($id)) {
                $items[] = $this->item('visitors', $list->map(fn ($v) => $v->name.($v->company ? ' · '.$v->company : ''))->all(), $list->count(), true, 'visitors.desk');
            }
            if ($list = $bookings->get($id)) {
                $items[] = $this->item('bookings', $list->map(fn ($b) => (string) $b->title)->all(), $list->count(), true, 'rooms.index');
            }
            if ($list = $boards->get($id)) {
                $items[] = $this->item('boards', $list->map(fn ($b) => (string) $b->title)->all(), $list->count(), false, 'boards.index');
            }
            $out[$id] = $items;
        }

        return $out;
    }

    /** Something someone has to act on before the person goes? @param  array<int, array{todo: bool}>  $items */
    public static function needsAction(array $items): bool
    {
        return count(array_filter($items, fn ($i) => $i['todo'])) > 0;
    }

    /** One line for a toast or a confirmation: "1 item on loan (Laptop Orion 14), 2 upcoming visitors". @param  array<int, array{key: string, count: int, names: string[], todo: bool}>  $items */
    public static function sentence(array $items, bool $onlyTodo = true): string
    {
        $parts = [];
        foreach ($items as $i) {
            if ($onlyTodo && ! $i['todo']) {
                continue;
            }
            $parts[] = trans_choice('privacy.offboarding.item.'.$i['key'], $i['count'], ['count' => $i['count']]).($i['names'] !== [] ? ' ('.implode(', ', $i['names']).')' : '');
        }

        return implode('; ', $parts);
    }

    /** @param  string[]  $names */
    private function item(string $key, array $names, int $count, bool $todo, ?string $route): array
    {
        $shown = array_slice($names, 0, self::NAMES);
        if ($count > count($shown)) {
            $shown[] = '…';
        }

        return ['key' => $key, 'count' => $count, 'names' => $shown, 'todo' => $todo, 'url' => $route && Route::has($route) ? route($route) : null];
    }
}
