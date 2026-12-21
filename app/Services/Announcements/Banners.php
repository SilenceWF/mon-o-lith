<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which banners a person sees, and closing one. */
class Banners
{
    /** At most this many are shown at once; the rest wait behind them. */
    public const MAX = 3;

    private const ORDER = ['urgent' => 0, 'warning' => 1, 'info' => 2];

    /** @return Collection<int, Announcement> on now, for this person, not closed by them, most important first */
    public function for(User $user): Collection
    {
        $mine = $user->departments()->pluck('departments.id')->all();
        $closed = DB::table('announcement_dismissals')->where('user_id', $user->id)->pluck('announcement_id')->all();

        return Announcement::live()->with('departments:id')->get()
            ->filter(fn (Announcement $a) => $this->reaches($a, $mine))
            ->reject(fn (Announcement $a) => $a->dismissible && in_array($a->id, $closed, true))
            ->sortBy([fn ($a, $b) => (self::ORDER[$a->level] ?? 3) <=> (self::ORDER[$b->level] ?? 3), fn ($a, $b) => $b->created_at <=> $a->created_at])
            ->values();
    }

    /** @param  int[]  $departmentIds the person's departments */
    public function reaches(Announcement $a, array $departmentIds): bool
    {
        return $a->audience === Announcement::ALL || $a->departments->pluck('id')->intersect($departmentIds)->isNotEmpty();
    }

    /** The people an announcement is for (active ones). @return Collection<int, User> */
    public function audience(Announcement $a): Collection
    {
        $query = User::where('is_active', true)->whereNull('anonymised_at');
        if ($a->audience === Announcement::DEPARTMENTS) {
            $query->whereHas('departments', fn ($d) => $d->whereIn('departments.id', $a->departments()->pluck('departments.id')));
        }

        return $query->get();
    }

    /** Closed by the person: it stays closed for them. A banner that cannot be closed is not closed. */
    public function dismiss(User $user, Announcement $a): bool
    {
        if (! $a->dismissible) {
            return false;
        }
        DB::table('announcement_dismissals')->updateOrInsert(['announcement_id' => $a->id, 'user_id' => $user->id], ['dismissed_at' => now()]);

        return true;
    }
}
