<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The first-run screen creates the first administrator, so it must not be open to whoever reaches a new
 * installation first. It asks for a setup code that only someone with access to the server can read:
 * SETUP_TOKEN in .env, or the code the Hub writes to storage/app/setup-token (also `php artisan setup:token`).
 */
class SetupToken
{
    public function path(): string
    {
        return storage_path('app/setup-token');
    }

    public function value(): string
    {
        if (filled($env = config('portal.setup_token'))) {
            return (string) $env;
        }
        if (! is_file($this->path())) {
            File::ensureDirectoryExists(dirname($this->path()));
            file_put_contents($this->path(), Str::random(24));
            @chmod($this->path(), 0600);
        }

        return trim((string) file_get_contents($this->path()));
    }

    public function matches(?string $given): bool
    {
        return is_string($given) && $given !== '' && hash_equals($this->value(), trim($given));
    }

    /** Called after a successful setup: the code is of no further use. */
    public function forget(): void
    {
        File::delete($this->path());
    }
}
