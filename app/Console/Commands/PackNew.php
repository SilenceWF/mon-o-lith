<?php

namespace App\Console\Commands;

use App\Packs\PackException;
use App\Packs\PackLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Start a company pack: copies the commented skeleton to packs/<slug>, fills in the company's name, languages, time zone and
 * first administrator, and checks that the result is a valid pack. New packs stay out of git (packs/* is ignored), so company
 * names and people never end up in the public repository by accident.
 */
class PackNew extends Command
{
    protected $signature = 'pack:new {slug : Folder name in packs/ (lowercase letters, digits, - and _)}
        {--name= : The company\'s short name (default: made from the folder name)}
        {--legal-name= : Legal name for the footer and emails (default: the short name)}
        {--locales=en : Interface languages, comma separated: el, en}
        {--default-locale= : Default language (default: the first of --locales)}
        {--timezone=Europe/Athens : Times are shown in this time zone}
        {--contact-email= : Who people contact for help}
        {--admin-name= : The first administrator\'s name}
        {--admin-email= : The first administrator\'s email}
        {--force : Replace the folder if it exists}';

    protected $description = 'Create a new company pack from the skeleton, ready to edit';

    public function handle(PackLoader $loader): int
    {
        $slug = (string) $this->argument('slug');
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $slug) || in_array($slug, ['demo', '_skeleton'], true)) {
            $this->error('Use lowercase letters, digits, - and _ for the folder name (not "demo"), for example: acme');

            return self::FAILURE;
        }
        $target = base_path('packs/'.$slug);
        if (File::exists($target) && ! $this->option('force')) {
            $this->error("packs/$slug already exists. Choose another name or use --force to replace it.");

            return self::FAILURE;
        }

        $available = array_map('basename', glob(lang_path('*'), GLOB_ONLYDIR) ?: []);
        $locales = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->option('locales'))))));
        if ($locales === [] || array_diff($locales, $available)) {
            $this->error('Languages must be some of: '.implode(', ', $available).'. To add a language, see docs/TRANSLATING.md.');

            return self::FAILURE;
        }
        $default = (string) ($this->option('default-locale') ?: $locales[0]);
        if (! in_array($default, $locales, true)) {
            $this->error('The default language must be one of --locales.');

            return self::FAILURE;
        }
        $timezone = (string) $this->option('timezone');
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            $this->error("Unknown time zone \"$timezone\". Examples: Europe/Athens, Europe/London, America/New_York.");

            return self::FAILURE;
        }

        $interactive = $this->input->isInteractive();
        $name = trim((string) ($this->option('name') ?: ($interactive ? $this->ask('Company name', Str::headline($slug)) : Str::headline($slug))));
        $legal = trim((string) ($this->option('legal-name') ?: $name));
        $adminName = trim((string) ($this->option('admin-name') ?: ($interactive ? $this->ask('First administrator: name', 'Jane Doe') : 'Jane Doe')));
        $adminEmail = strtolower(trim((string) ($this->option('admin-email') ?: ($interactive ? $this->ask('First administrator: email', 'jane.doe@example.com') : 'jane.doe@example.com'))));
        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $this->error('The administrator email does not look right.');

            return self::FAILURE;
        }
        $contact = trim((string) ($this->option('contact-email') ?: $adminEmail));

        if (File::exists($target)) {
            File::deleteDirectory($target);
        }
        File::copyDirectory(base_path('packs/_skeleton'), $target);

        $texts = fn (string $text): string => '{ '.implode(', ', array_map(fn ($l) => $l.': '.json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $locales)).' }';
        foreach (['pack.yaml', 'departments.yaml', 'roles.yaml', 'apps.yaml', 'rooms.yaml', 'assets.yaml'] as $file) {
            $path = "$target/$file";
            $yaml = (string) file_get_contents($path);
            if ($file === 'pack.yaml') {
                $yaml = $this->fillManifest($yaml, compact('slug', 'name', 'legal', 'contact', 'timezone', 'default', 'locales'), $texts);
            }
            // Every { en: "…" } becomes a text per chosen language (to translate later; until then the English shows).
            $yaml = (string) preg_replace_callback('/\{ en: "((?:[^"\\\\]|\\\\.)*)" \}/', fn ($m) => count($locales) === 1 && $locales[0] === 'en' ? $m[0] : '{ '.implode(', ', array_map(fn ($l) => $l.': "'.$m[1].'"', $locales)).' }', $yaml);
            file_put_contents($path, $yaml);
        }
        file_put_contents("$target/people.csv", "name,email,roles,departments,job_title,password\n".$this->csvLine([$adminName, $adminEmail, 'admin', 'it*', 'IT Manager', ''])."\n");

        try {
            $loader->read($target);
        } catch (PackException $e) {
            $this->error('The new pack has problems (this is a bug, please report it):');
            foreach ($e->errors as $error) {
                $this->line('  - '.$error);
            }

            return self::FAILURE;
        }

        $this->info("Created packs/$slug and checked it: it is a valid pack.");
        $this->newLine();
        $this->line('Next:');
        $this->line("  1. Edit the files in packs/$slug (docs/PACK_GUIDE.md explains each one; every file is commented).");
        $this->line("  2. php artisan pack:install packs/$slug --validate-only   # lists every problem, changes nothing");
        $this->line("  3. php artisan pack:install packs/$slug");
        $this->line("  4. php artisan user:password $adminEmail   # to sign in before Microsoft Entra is set up");
        $this->newLine();
        $this->comment("packs/$slug is ignored by git, so your company's names and people stay private. Keep a backup of this folder.");
        if (count($locales) > 1) {
            $this->comment('The texts are in English for every language for now: translate them in the files.');
        }
        if ($adminEmail === 'jane.doe@example.com') {
            $this->warn('The first administrator is still the placeholder Jane Doe: change people.csv before installing.');
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $v */
    private function fillManifest(string $yaml, array $v, callable $texts): string
    {
        $set = function (string $pattern, string $replacement) use (&$yaml): void {
            $yaml = (string) preg_replace($pattern, $replacement, $yaml, 1, $count);
            if ($count !== 1) {
                throw new \RuntimeException("The skeleton's pack.yaml no longer matches what pack:new expects ($pattern).");
            }
        };
        $quote = fn (string $s) => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $set('/^slug: .*$/m', 'slug: '.$v['slug']);
        $set('/^  name: .*$/m', '  name: '.$quote($v['name']));
        $set('/^  hub_name: .*$/m', '  hub_name: '.$texts($v['name'].' Hub'));
        $set('/^  legal_name: .*$/m', '  legal_name: '.$quote($v['legal']));
        $set('/^  contact_email: .*$/m', '  contact_email: '.$v['contact']);
        $set('/^locales: .*$/m', 'locales: ['.implode(', ', $v['locales']).']');
        $set('/^default_locale: .*$/m', 'default_locale: '.$v['default']);
        $set('/^timezone: .*$/m', 'timezone: '.$v['timezone']);

        return $yaml;
    }

    /** @param  array<int, string>  $fields */
    private function csvLine(array $fields): string
    {
        $out = fopen('php://memory', 'r+');
        fputcsv($out, $fields, ',', '"', '\\', "\n");
        rewind($out);

        return rtrim((string) stream_get_contents($out), "\n");
    }
}
