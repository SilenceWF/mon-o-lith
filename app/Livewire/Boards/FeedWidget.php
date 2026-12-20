<?php

namespace App\Livewire\Boards;

use App\Models\Board;
use App\Services\Boards\BoardAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** "On the boards" on the home page: pinned company boards, and shared boards that changed since this person last looked. */
class FeedWidget extends Component
{
    public function render()
    {
        $me = auth()->user();
        if (! $me || ! $me->is_active || ! $me->hasPermission('boards.view')) {
            return '<div></div>';
        }

        $reads = DB::table('board_reads')->where('user_id', $me->id)->pluck('rev', 'board_id');
        $shared = app(BoardAccess::class)->visibleTo($me)->active()->where('scope', '!=', Board::PERSONAL)->where('rev', '>', 0)
            ->orderByDesc('pinned')->orderByDesc('updated_at')->limit(30)->get(['id', 'title', 'scope', 'department_id', 'owner_id', 'pinned', 'rev', 'updated_at']);

        $items = $shared->filter(fn (Board $b) => $b->pinned || ($b->owner_id !== $me->id && $b->rev > (int) ($reads[$b->id] ?? 0)))->take(4)->values();
        if ($items->isEmpty()) {
            return '<div></div>';
        }

        return view('livewire.boards.feed-widget', ['items' => $items, 'reads' => $reads, 'me' => $me]);
    }
}
