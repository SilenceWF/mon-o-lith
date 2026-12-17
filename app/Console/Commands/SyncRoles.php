<?php

namespace App\Console\Commands;

use App\Services\Roles;
use Illuminate\Console\Command;

class SyncRoles extends Command
{
    protected $signature = 'hub:sync-roles';

    protected $description = 'Create missing system roles and give new permissions their default grants (run after an update)';

    public function handle(Roles $roles): int
    {
        $granted = $roles->syncDefaults();
        $this->info($granted ? "Gave $granted new default permission grant(s)." : 'Roles are up to date.');

        return self::SUCCESS;
    }
}
