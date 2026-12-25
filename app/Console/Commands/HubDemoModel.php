<?php

namespace App\Console\Commands;

use App\Support\PublicDemo;
use Illuminate\Console\Command;

/** For a public demo (docs/PUBLIC_DEMO.md): builds today's fictional company, which visitors get a copy of, and deletes copies nobody uses. */
class HubDemoModel extends Command
{
    protected $signature = 'hub:demo-model';

    protected $description = 'Prepare the company that visitors of a public demo get a copy of (needs HUB_DEMO_PUBLIC=true)';

    public function handle(PublicDemo $demo): int
    {
        if (! PublicDemo::on()) {
            $this->error('This Hub is not a public demo (HUB_DEMO_PUBLIC is not true).');

            return self::FAILURE;
        }
        $gone = $demo->sweep();
        $built = ! $demo->modelIsFresh();
        if ($built) {
            $demo->build();
        }
        $this->info(($built ? 'Today\'s model is ready.' : 'Today\'s model was ready already.')." Copies deleted: $gone.");

        return self::SUCCESS;
    }
}
