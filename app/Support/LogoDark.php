<?php

namespace App\Support;

/**
 * The logo for the dark theme. Glass is light in the light theme and dark in the dark theme, so a
 * wordmark that reads on one often vanishes on the other: a pack can give a second logo (branding.logo_dark).
 * Without one, the normal logo is used in both themes.
 */
class LogoDark extends Logo
{
    protected const KEY = 'logo_dark';
}
