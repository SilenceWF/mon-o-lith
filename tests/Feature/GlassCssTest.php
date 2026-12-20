<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * Guards the structure that makes the glass blur work (see the comment above "@utility glass" in app.css).
 * Cheap to break by accident, and invisible until somebody notices a menu that does not blur.
 */
class GlassCssTest extends TestCase
{
    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');
    }

    /** The text of one @utility block (to the closing brace at column 0). */
    private function utility(string $name): string
    {
        preg_match('/^@utility '.preg_quote($name, '/').' \{\n(.*?)^\}/ms', $this->css(), $m);
        $this->assertNotEmpty($m, "@utility $name not found");

        return $m[1];
    }

    public function test_the_blur_lives_on_an_inner_layer_never_on_the_glass_element_itself(): void
    {
        $glass = $this->utility('glass');
        // Take out the ::before block, what is left must not mention backdrop-filter.
        $outside = preg_replace('/&(?:\[data-drawn\])?::before \{.*?\n    \}/s', '', $glass);

        $this->assertStringContainsString('&::before', $glass);
        $this->assertSame(0, substr_count($outside, 'backdrop-filter'), 'a backdrop-filter on the element traps every menu inside it');
    }

    public function test_blur_comes_before_the_lens_in_the_filter_chain(): void
    {
        preg_match('/^\s+backdrop-filter: (.+);$/m', $this->utility('glass'), $m);

        $this->assertNotEmpty($m);
        $this->assertMatchesRegularExpression('/^blur\(var\(--lg-blur\)\) var\(--lg-filter, \) saturate\(/', $m[1], 'lens first would hardly blur in Chromium');
    }

    public function test_the_lit_edge_is_painted_by_the_engine_with_a_soft_stand_in_before_it(): void
    {
        $glass = $this->utility('glass');

        $this->assertStringContainsString('var(--lg-rim, none)', $glass, 'the engine paints the rim into --lg-rim');
        $this->assertStringContainsString('&:not([data-rim])::after', $glass, 'a soft stand-in until the rim is painted');
        // The stand-in ring and the tokens behind it must stay soft: this was once too bright ("the border is too intense").
        $css = $this->css();
        preg_match('/--lg-rim-shine: ([0-9.]+);/', $css, $shine);
        $this->assertLessThanOrEqual(0.2, (float) $shine[1]);
        preg_match('/--lg-arc: ([0-9.]+);/', $css, $arc);
        $this->assertLessThanOrEqual(0.3, (float) $arc[1]);
    }

    public function test_no_other_rule_gives_a_glass_element_its_own_backdrop_filter(): void
    {
        // The calendar header and the swatch labels are small, self-contained exceptions that contain no floating panels.
        preg_match_all('/^([^\n{}@]+)\{[^}]*backdrop-filter/m', $this->css(), $m);
        $selectors = array_map('trim', $m[1]);

        foreach ($selectors as $selector) {
            $this->assertMatchesRegularExpression('/^(\.rg-head|\.swatch-label|&::before|&\[data-drawn\]::before)$/', $selector, "unexpected backdrop-filter on $selector");
        }
    }

    public function test_panels_that_hold_glass_do_not_fade_with_opacity(): void
    {
        $views = dirname(__DIR__, 2).'/resources/views';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                // x-transition.opacity on a glass element would make it a backdrop root while it fades.
                if (preg_match('/class="[^"]*\bglass(-strong|-tint)?\b[^"]*"[^>]*x-transition[^>]*opacity|x-transition[^>]*opacity[^>]*class="[^"]*\bglass(-strong|-tint)?\b/', $line)) {
                    $this->fail($file->getFilename().':'.($n + 1).' fades a glass element with opacity; use scale or translate');
                }
            }
        }
        $this->addToAssertionCount(1);
    }
}
