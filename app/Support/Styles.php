<?php

namespace App\Support;

use App\Models\User;

/**
 * The look of the whole Hub: how panels, buttons, fields and the background feel. Colours (the company's accent, light or
 * dark) are separate and stay the company's own; a style only changes materials, edges, shadows, radii and mood.
 *
 *   glass     Liquid Glass: translucent panes over the background (the original look).
 *   clean     Modern clean: crisp white surfaces, hairlines, soft shadows.
 *   minimal   Minimal: flat and quiet, no shadows, a plain background.
 *   cartoon   Cartoon: anime style. Indigo outlines and hard lavender shadows on what you press, italic headlines, springy
 *             controls and drawn impact bursts (resources/js/sakuga.js).
 *   pastel    Pastel: cream and blush (a plum dusk in the dark theme), a calm serif for headlines, soft layered shadows,
 *             quietly tinted tiles.
 *
 * The company chooses the default (pack: branding.style); everybody can pick their own in Appearance. The choice is
 * applied as <html data-style="…"> (see resources/css/styles.css).
 */
class Styles
{
    public const KEYS = ['glass', 'clean', 'minimal', 'cartoon', 'pastel'];

    public const DEFAULT = 'glass';

    public function __construct(private Settings $settings) {}

    public function isKnown(?string $key): bool
    {
        return is_string($key) && in_array($key, self::KEYS, true);
    }

    /** What people get until they choose. */
    public function companyDefault(): string
    {
        $key = ((array) $this->settings->get('branding', []))['style'] ?? null;

        return $this->isKnown($key) ? $key : self::DEFAULT;
    }

    /** The person's own choice, if they made one that is still valid. */
    public function chosen(?User $user): ?string
    {
        $key = $user ? $user->pref('style') : session('style');

        return $this->isKnown($key) ? $key : null;
    }

    public function resolve(?User $user): string
    {
        return $this->chosen($user) ?? $this->companyDefault();
    }

    /** Keep a choice (the company's own default is not a personal choice: it keeps following the company). */
    public function select(?User $user, string $key): bool
    {
        if (! $this->isKnown($key)) {
            return false;
        }
        $value = $key === $this->companyDefault() ? null : $key;
        if ($user) {
            $user->setPref('style', $value);
        } elseif ($value === null) {
            session()->forget('style');
        } else {
            session(['style' => $value]);
        }

        return true;
    }

    /** Back to the company's choice. */
    public function reset(?User $user): void
    {
        $user ? $user->setPref('style', null) : session()->forget('style');
    }
}
