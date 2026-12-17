<?php

namespace App\Livewire\Admin\Concerns;

use Illuminate\Support\Str;

/** Names and descriptions kept per interface language: ['el' => '…', 'en' => '…']. */
trait HasTranslatableNames
{
    /** @return string[] language codes offered in this installation */
    protected function languages(): array
    {
        return ui_locales();
    }

    /** One empty text per language, to bind form fields to. */
    protected function emptyTexts(): array
    {
        return array_fill_keys($this->languages(), '');
    }

    /** Stored value (string or locale map) → form fields. */
    protected function textsFrom(mixed $value): array
    {
        $texts = $this->emptyTexts();
        if (is_array($value)) {
            foreach ($value as $language => $text) {
                $texts[$language] = (string) $text;
            }
        } elseif (filled($value)) {
            $texts[(string) setting('default_locale', $this->languages()[0] ?? 'en')] = (string) $value;
        }

        return $texts;
    }

    /** Form fields → value to store (blank languages dropped). */
    protected function packTexts(array $texts): array
    {
        $packed = [];
        foreach ($this->languages() as $language) {
            $text = trim((string) ($texts[$language] ?? ''));
            if ($text !== '') {
                $packed[$language] = $text;
            }
        }

        return $packed;
    }

    /** A short Latin key from the first name that has one, e.g. "Quality Control" → "quality-control". */
    protected function keyFrom(array $texts, ?string $preferred = 'en'): string
    {
        $candidates = array_filter([$texts[$preferred] ?? null, ...array_values($texts)], fn ($t) => filled($t));
        $first = (string) ($candidates[array_key_first($candidates)] ?? '');

        return Str::slug(Str::ascii($first), '-');
    }

    /** $base, or $base-2, $base-3… until $taken says it is free. */
    protected function uniqueKey(string $base, callable $taken): string
    {
        $key = $base;
        for ($i = 2; $taken($key); $i++) {
            $key = $base.'-'.$i;
        }

        return $key;
    }
}
