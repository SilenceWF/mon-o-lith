<?php

namespace App\Modules\Assets;

use App\Notifications\AssetOverdue;
use App\Services\Assets\Equipment;
use Illuminate\Console\Command;
use Throwable;

class RemindOverdueCommand extends Command
{
    protected $signature = 'assets:remind-overdue';

    protected $description = 'Tell the people who still have equipment or a vehicle that was due back (once a day each)';

    public function handle(Equipment $equipment): int
    {
        $sent = 0;
        $equipment->overdueToRemind()->with(['asset', 'holder'])->chunkById(100, function ($loans) use (&$sent) {
            foreach ($loans as $loan) {
                // Claim it first, so two runs at the same moment tell the person once.
                $claimed = $loan->newQuery()->whereKey($loan->id)->whereNull('returned_at')
                    ->where(fn ($q) => $q->whereNull('overdue_notified_at')->orWhere('overdue_notified_at', '<', now()->subDay()))
                    ->update(['overdue_notified_at' => now()]);
                if (! $claimed) {
                    continue;
                }
                if ($loan->holder?->is_active) {
                    try {
                        $loan->holder->notify(new AssetOverdue($loan));
                        $sent++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            }
        });
        $this->info("Reminded $sent person(s).");

        return self::SUCCESS;
    }
}
