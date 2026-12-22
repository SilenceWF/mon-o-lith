<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Support\DemoData;
use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * "Try it in a minute": installs the fictional demo company (packs/demo), says which language to open in and, with --sample, adds a few bookings,
 * a visitor, a banner and so on so that nothing is empty. Runs on a Hub that has no company yet, or that already is the demo, and refuses anything else:
 * the demo's people have a well-known password.
 */
class HubDemo extends Command
{
    protected $signature = 'hub:demo {--locale=en : Language to open in: el or en} {--sample : Also add sample bookings, a visitor, a banner and a new starter}';

    protected $description = 'Set up the fictional demo company (for trying the Hub out; never on a Hub that is in use)';

    public function handle(PackLoader $loader, Settings $settings, DemoData $sample): int
    {
        $slug = $settings->get('pack.slug');
        if ($slug !== null && $slug !== 'demo') {
            $this->error("This Hub already belongs to a company ('$slug'). The demo has people with a well-known password and is only for a Hub that has no company yet.");

            return self::FAILURE;
        }
        if ($slug === null && User::query()->exists()) {
            $this->error('This Hub already has people. The demo has people with a well-known password and is only for a Hub that is empty.');

            return self::FAILURE;
        }
        $locale = (string) $this->option('locale');
        if (! in_array($locale, ['el', 'en'], true)) {
            $this->error('The language must be el or en.');

            return self::FAILURE;
        }

        try {
            $loader->install(base_path('packs/demo'));
        } catch (PackException $e) {
            $this->error('The demo pack has problems:');
            foreach ($e->errors as $error) {
                $this->line('  - '.$error);
            }

            return self::FAILURE;
        }
        $settings->set('default_locale', $locale);
        $this->info('The demo company (Helios Foods, fictional) is ready.');

        if ($this->option('sample')) {
            $made = $sample->seed();
            $this->line($made === [] ? 'Sample content was already there.' : 'Added sample content: '.collect($made)->countBy()->map(fn (int $n, string $what) => $n > 1 ? "$what (×$n)" : $what)->implode(', ').'.');
        }
        $this->newLine();
        $this->line('Sign in as admin@helios-foods.example (or manager@, employee@, auditor@, reception@ at the same address) with the password: password');
        $this->warn('The demo people share a well-known password: keep this Hub off the network.');

        return self::SUCCESS;
    }
}
