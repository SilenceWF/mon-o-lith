<?php

namespace App\Support;

/** The Hub's version: the newest numbered heading in CHANGELOG.md ("## 0.1.1 (2026-…)"). "dev" when there is none. */
class Version
{
    public static function current(): string
    {
        static $version = null;
        if ($version !== null) {
            return $version;
        }
        $file = base_path('CHANGELOG.md');
        if (is_readable($file) && preg_match('/^## (\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)\b/m', (string) file_get_contents($file), $m)) {
            return $version = $m[1];
        }

        return $version = 'dev';
    }
}
