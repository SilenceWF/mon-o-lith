<?php

namespace App\Support;

use Normalizer;

class Text
{
    /**
     * Text prepared for "does this contain that" searches: lower case, no accents, Greek final sigma
     * folded, so "ΠΟΙΟΤΗΤΑ", "ποιότητα" and "Ποιοτητα" all match each other. (SQL LIKE does this for Latin
     * letters only on some databases, never reliably for Greek.)
     */
    public static function plain(?string $text): string
    {
        $text = (string) $text;
        $text = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
        $text = preg_replace('/\p{Mn}+/u', '', $text) ?? $text;

        return strtr(mb_strtolower($text), ['ς' => 'σ']);
    }
}
