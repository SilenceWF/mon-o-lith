<?php

namespace App\Console\Commands;

use App\Services\ModuleTiles;
use App\Services\Roles;
use Illuminate\Console\Command;

class SyncRoles extends Command
{
    protected $signature = 'hub:sync-roles';

    protected $description = 'Create missing system roles give new permissions their default grants and add launcher tiles for new modules (run after an update)';

    public function handle(Roles $roles, ModuleTiles $tiles): int
    {
        $granted = $roles->syncDefaults();
        $this->info($granted ? "Gave $granted new default permission grant(s)." : 'Roles are up to date.');
        if ($added = $tiles->offer()) {
            $this->info("Added $added launcher tile(s) for new modules.");
        }

        return self::SUCCESS;
    }
}
