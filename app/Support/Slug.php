<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Greek-friendly slugs, the way people would spell the words in Latin letters ("Ευχαριστώ" → "efcharisto"). */
class Slug
{
    private const MAP = [
        'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i', 'θ' => 'th', 'ι' => 'i', 'κ' => 'k',
        'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't',
        'υ' => 'y', 'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o',
    ];

    public static function make(string $text, string $separator = '-', int $max = 100): string
    {
        $s = mb_strtolower($text);
        // Drop Greek accents (ά → α, ϊ → ι) before mapping.
        $s = \Normalizer::normalize($s, \Normalizer::FORM_D) ?: $s;
        $s = preg_replace('/\p{Mn}/u', '', $s);
        $s = str_replace('ου', 'ou', $s);
        $s = preg_replace_callback('/([αε])υ(?=[αεηιουωβγδζλμνρ]|$)/u', fn ($m) => self::MAP[$m[1]].'v', $s);
        $s = preg_replace_callback('/([αε])υ/u', fn ($m) => self::MAP[$m[1]].'f', $s);
        $s = strtr($s, self::MAP);
        $s = Str::ascii($s);
        $s = trim(preg_replace('/[^a-z0-9]+/', $separator, $s), $separator);

        return rtrim(substr($s, 0, $max), $separator);
    }
}
