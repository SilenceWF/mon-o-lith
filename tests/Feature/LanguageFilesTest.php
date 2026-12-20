<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every language folder in lang/ has the same files and keys as English, and keeps the placeholders (:name, :count) and the
 * plural form, so a half-finished translation shows up here instead of as a missing word on screen. See docs/TRANSLATING.md.
 */
class LanguageFilesTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function languages(): array
    {
        $others = array_filter(array_map('basename', glob(dirname(__DIR__, 2).'/lang/*', GLOB_ONLYDIR) ?: []), fn ($l) => $l !== 'en');

        return array_combine($others, array_map(fn ($l) => [$l], $others)) ?: [];
    }

    private function load(string $locale, string $file): array
    {
        return Arr::dot(require lang_path("$locale/$file"));
    }

    private function files(string $locale): array
    {
        return array_map('basename', glob(lang_path("$locale/*.php")) ?: []);
    }

    #[DataProvider('languages')]
    public function test_the_language_has_every_file_and_key_english_has(string $locale): void
    {
        $this->assertSame($this->files('en'), $this->files($locale), "lang/$locale must have the same files as lang/en");

        $missing = [];
        $extra = [];
        foreach ($this->files('en') as $file) {
            $en = $this->load('en', $file);
            $other = $this->load($locale, $file);
            foreach (array_diff_key($en, $other) as $key => $_) {
                $missing[] = "$file: $key";
            }
            foreach (array_diff_key($other, $en) as $key => $_) {
                $extra[] = "$file: $key";
            }
        }
        $this->assertSame([], $missing, "missing in lang/$locale (translate these)");
        $this->assertSame([], $extra, "in lang/$locale but not in English (remove, or add to English)");
    }

    #[DataProvider('languages')]
    public function test_the_language_keeps_the_placeholders_of_every_text(string $locale): void
    {
        $broken = [];
        foreach ($this->files('en') as $file) {
            foreach ($this->load('en', $file) as $key => $english) {
                $translated = $this->load($locale, $file)[$key] ?? null;
                if (! is_string($english) || ! is_string($translated)) {
                    continue;
                }
                $wanted = $this->placeholders($english);
                if ($wanted !== $this->placeholders($translated)) {
                    $broken[] = "$file: $key (needs ".implode(' ', $wanted).')';
                }
            }
        }
        $this->assertSame([], $broken, "placeholders (:name, :count) must be kept in lang/$locale");
    }

    #[DataProvider('languages')]
    public function test_the_language_keeps_the_plural_form(string $locale): void
    {
        $broken = [];
        foreach ($this->files('en') as $file) {
            foreach ($this->load('en', $file) as $key => $english) {
                $translated = $this->load($locale, $file)[$key] ?? null;
                if (is_string($english) && is_string($translated) && preg_match('/^\{\d\}|\|\[/', $english) && ! preg_match('/^\{\d\}|\|\[/', $translated)) {
                    $broken[] = "$file: $key";
                }
            }
        }
        $this->assertSame([], $broken, "texts that change with a number must keep the {1} … |[2,*] … form in lang/$locale");
    }

    public function test_english_itself_has_no_empty_texts(): void
    {
        $empty = [];
        foreach ($this->files('en') as $file) {
            foreach ($this->load('en', $file) as $key => $text) {
                if ($text === '') {
                    $empty[] = "$file: $key";
                }
            }
        }
        $this->assertSame([], $empty);
    }

    /** @return string[] */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+[a-z0-9_]*/i', $text, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    }
}
