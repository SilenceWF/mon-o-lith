<?php

namespace App\Console\Commands;

use App\Support\SetupToken;
use Illuminate\Console\Command;

class SetupTokenCommand extends Command
{
    protected $signature = 'setup:token';

    protected $description = 'Show the code that unlocks the first-run setup screen';

    public function handle(SetupToken $token): int
    {
        $this->line($token->value());
        $this->comment('Enter this code on the setup screen. Or install a pack from the command line instead: php artisan pack:install packs/<folder>');

        return self::SUCCESS;
    }
}
