<?php

namespace App\Support;

use App\Packs\PackException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A Hub anybody on the internet may try (HUB_DEMO_PUBLIC=true, docs/PUBLIC_DEMO.md). Every visitor gets a company of
 * their own: a copy of the fictional one, with its own database and its own folder for files. Nobody sees what somebody
 * else does, nothing has to be reset, and a copy nobody uses is deleted.
 *
 * It never opens the database this Hub is configured with: a request works on a copy, or on the model the copies are made from.
 */
class PublicDemo
{
    public const COOKIE = 'hub_demo';

    /** The demo people a visitor can become, by the name of their address. */
    public const PEOPLE = ['admin', 'manager', 'employee', 'reception', 'auditor'];

    /** A copy that has grown past this is somebody filling the disk. It is not opened again, and swept away like any other. */
    private const MAX_BYTES = 20 * 1024 * 1024;

    public static function on(): bool
    {
        return (bool) config('portal.demo.public');
    }

    public function root(): string
    {
        return (string) config('portal.demo.dir');
    }

    public function has(?string $id): bool
    {
        if ($id === null || preg_match('/^[a-zA-Z0-9]{40}$/', $id) !== 1) {
            return false;
        }
        $database = $this->root().'/'.$id.'/database.sqlite';

        return is_file($database) && filesize($database) <= self::MAX_BYTES;
    }

    /** Work on this visitor's copy for the rest of the request. */
    public function open(string $id): void
    {
        $dir = $this->root().'/'.$id;
        touch($dir.'/used');
        $this->enter($dir);
        config(['session.driver' => 'database', 'cache.default' => 'database']);
    }

    /** Pictures, icons and visitors who never come back: they see the model and leave nothing in it. */
    public function openModel(): bool
    {
        if (! is_file($this->model().'/database.sqlite')) {
            return false;
        }
        $this->enter($this->model());

        return true;
    }

    /** False when this address has asked for too many, or when the house is full. */
    public function mayCreate(?string $ip): bool
    {
        $limiter = new RateLimiter(Cache::store('file'));
        $key = 'demo:'.hash_hmac('sha256', (string) $ip, (string) config('app.key'));
        if ($limiter->tooManyAttempts($key, (int) config('portal.demo.per_hour'))) {
            return false;
        }
        $limiter->hit($key, 3600);
        $this->sweep();

        return count($this->copies()) < (int) config('portal.demo.max');
    }

    /** A new copy of today's model. */
    public function create(): string
    {
        $id = Str::random(40);
        $dir = $this->root().'/'.$id;
        // Copied under another name first: a copy that is not whole can never be opened.
        $this->locked(LOCK_SH, function () use ($dir) {
            if (! File::copyDirectory($this->model(), $dir.'.part') || ! File::move($dir.'.part', $dir)) {
                throw new RuntimeException('The demo could not be copied.');
            }
        });

        return $id;
    }

    public function forget(?string $id): void
    {
        if ($this->has($id)) {
            DB::purge('sqlite');
            File::deleteDirectory($this->root().'/'.$id);
        }
    }

    /** The sample bookings are for today, so yesterday's model is out of date. */
    public function modelIsFresh(): bool
    {
        return is_file($this->model().'/day') && trim((string) file_get_contents($this->model().'/day')) === $this->today();
    }

    /** Builds today's model: about two seconds, once a day. One at a time. */
    public function build(): void
    {
        $this->locked(LOCK_EX, function () {
            if ($this->modelIsFresh()) {
                return; // somebody else has just done it
            }
            $new = $this->root().'/.new';
            File::deleteDirectory($new);
            File::ensureDirectoryExists($new.'/storage/app');
            touch($new.'/database.sqlite');
            $this->enter($new);
            Artisan::call('migrate', ['--force' => true]);
            if (Artisan::call('hub:demo', ['--sample' => true, '--locale' => (string) config('portal.demo.locale')]) !== 0) {
                throw new PackException([trim(Artisan::output())]);
            }
            DB::purge('sqlite');
            file_put_contents($new.'/day', $this->today());

            $old = $this->root().'/.old';
            File::deleteDirectory($old);
            if (is_dir($this->model())) {
                File::move($this->model(), $old);
            }
            File::move($new, $this->model());
            File::deleteDirectory($old);
        });
    }

    /** Copies may be made side by side, but not while the model is being replaced. */
    private function locked(int $how, callable $work): void
    {
        File::ensureDirectoryExists($this->root());
        $lock = fopen($this->root().'/.lock', 'c');
        if (! $lock || ! flock($lock, $how)) {
            throw new RuntimeException('The demo folder is not writable.');
        }
        try {
            $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Deletes the copies nobody has used for a while. */
    public function sweep(): int
    {
        $before = now()->subMinutes((int) config('portal.demo.minutes'))->getTimestamp();
        $gone = 0;
        foreach ($this->copies() as $dir) {
            if ((int) @filemtime(is_file($dir.'/used') ? $dir.'/used' : $dir) < $before) {
                File::deleteDirectory($dir);
                $gone++;
            }
        }

        return $gone;
    }

    /** @return string[] */
    private function copies(): array
    {
        return array_values(array_filter(glob($this->root().'/*', GLOB_ONLYDIR) ?: [], fn (string $dir) => preg_match('/^[a-zA-Z0-9]{40}(\.part)?$/', basename($dir)) === 1));
    }

    private function model(): string
    {
        return $this->root().'/.model';
    }

    private function today(): string
    {
        return Carbon::now(config('app.timezone'))->toDateString().' '.config('portal.demo.locale');
    }

    /**
     * Points everything that remembers something at one folder, and switches off everything that reaches outside:
     * no email, no push, no Microsoft 365, whatever the environment says.
     */
    private function enter(string $dir): void
    {
        DB::purge('sqlite');
        $storage = $dir.'/storage';
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $dir.'/database.sqlite',
            'session.driver' => 'array',
            'session.connection' => null,
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'mail.default' => 'array',
            'broadcasting.default' => 'null',
            'services.microsoft.client_id' => null,
            'services.microsoft.client_secret' => null,
            'portal.live.mode' => 'poll',
            'portal.local_auth' => true,
            'portal.push.enabled' => false,
            'portal.backup.enabled' => false,
            'portal.backup.copy_to' => null,
            'portal.backup.dir' => $storage.'/app/backups',
            'filesystems.disks.local.root' => $storage.'/app/private',
            'filesystems.disks.public.root' => $storage.'/app/public',
        ]);
        app()->useStoragePath($storage);
        app(Settings::class)->flush();
    }
}
