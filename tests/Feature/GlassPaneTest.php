<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The glass surface is a layer inside the element. If the same element also scrolls its content, the surface scrolls away with it
 * and whatever is past the edge floats outside the pane. So: the surface on an outer box, the scrolling on a box inside it.
 */
class GlassPaneTest extends TestCase
{
    public function test_no_glass_pane_scrolls_its_own_content(): void
    {
        $offenders = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/class="([^"]*)"/', $file->getContents(), $found);
            foreach ($found[1] as $classes) {
                if (preg_match('/(?<![\w-])(glass(-strong|-clear|-tint)?|card|card-click|tile)(?![\w-])/', $classes) && preg_match('/(?<![\w-])overflow(-x|-y)?-(auto|scroll)(?![\w-])/', $classes)) {
                    $offenders[] = $file->getRelativePathname().': '.$classes;
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
