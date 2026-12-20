<?php

namespace App\Modules\Boards;

use App\Models\Board;
use App\Models\BoardElement;
use Illuminate\Console\Command;

/**
 * Forget deleted board items once every open browser has long since heard about them. A browser that was closed for
 * longer than that reloads the board instead of asking for changes (Board::floor says where that line is).
 */
class PruneBoardsCommand extends Command
{
    protected $signature = 'boards:prune {--days=14 : How long deleted items are remembered}';

    protected $description = 'Remove deleted board items that every browser has had time to hear about';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $total = 0;

        BoardElement::query()->where('deleted', true)->where('updated_at', '<', $cutoff)->distinct()->pluck('board_id')->each(function ($boardId) use ($cutoff, &$total) {
            $q = BoardElement::query()->where('board_id', $boardId)->where('deleted', true)->where('updated_at', '<', $cutoff);
            $top = (int) $q->max('rev');
            $total += $q->delete();
            Board::query()->whereKey($boardId)->where('floor', '<', $top)->update(['floor' => $top]);
        });

        $this->info("Forgot {$total} deleted item(s).");

        return self::SUCCESS;
    }
}
