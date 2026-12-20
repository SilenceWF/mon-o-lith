<?php

namespace Tests\Feature;

use App\Livewire\Appearance;
use App\Support\Settings;
use App\Support\Styles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class StylesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function styles(): Styles
    {
        return app(Styles::class);
    }

    private function companyStyle(?string $key): void
    {
        $branding = (array) setting('branding', []);
        $key === null ? $branding = array_diff_key($branding, ['style' => 1]) : $branding['style'] = $key;
        app(Settings::class)->set('branding', $branding);
    }

    public function test_liquid_glass_is_the_default_and_the_company_can_choose_another(): void
    {
        $this->assertSame('glass', $this->styles()->resolve(null));

        $this->companyStyle('pastel');
        $this->assertSame('pastel', $this->styles()->resolve(null));
        $this->assertSame('pastel', $this->styles()->resolve($this->makeUser()));

        $this->companyStyle('does-not-exist');
        $this->assertSame('glass', $this->styles()->resolve(null), 'an unknown company style falls back');
    }

    public function test_a_person_choice_wins_and_choosing_the_company_style_keeps_following_the_company(): void
    {
        $user = $this->makeUser();
        $this->companyStyle('clean');

        $this->assertTrue($this->styles()->select($user, 'cartoon'));
        $this->assertSame('cartoon', $this->styles()->resolve($user->fresh()));
        $this->assertSame('clean', $this->styles()->resolve($this->makeUser()), 'other people are not affected');

        $this->assertTrue($this->styles()->select($user, 'clean'));
        $this->assertNull($user->fresh()->pref('style'), 'the company default is not stored as a personal choice');
        $this->companyStyle('minimal');
        $this->assertSame('minimal', $this->styles()->resolve($user->fresh()));

        $this->assertFalse($this->styles()->select($user, 'neon'));
        $user->setPref('style', '"><script>');
        $this->assertSame('minimal', $this->styles()->resolve($user->fresh()), 'a stored value that is no longer valid is ignored');
    }

    public function test_visitors_keep_their_choice_in_the_session(): void
    {
        $this->styles()->select(null, 'minimal');
        $this->assertSame('minimal', $this->styles()->resolve(null));
        $this->styles()->reset(null);
        $this->assertSame('glass', $this->styles()->resolve(null));
    }

    public function test_the_page_carries_the_style_before_the_first_paint(): void
    {
        $user = $this->makeUser(['employee']);
        $this->styles()->select($user, 'cartoon');

        $this->actingAs($user->fresh())->get('/')->assertOk()->assertSee('d.dataset.style = "cartoon"', false);
    }

    public function test_the_appearance_panel_offers_every_style_and_applies_the_choice_at_once(): void
    {
        $user = $this->makeUser();
        $page = Livewire::actingAs($user)->test(Appearance::class)->assertSet('style', 'glass');
        foreach (Styles::KEYS as $key) {
            $page->assertSeeHtml("chooseStyle('$key')")->assertSee(__('appearance.styles.'.$key.'.name'));
        }

        $page->call('chooseStyle', 'pastel')->assertSet('style', 'pastel')->assertDispatched('style-changed', style: 'pastel');
        $this->assertSame('pastel', $user->fresh()->pref('style'));

        $page->call('chooseStyle', 'neon')->assertSet('style', 'pastel')->assertNotDispatched('style-changed', style: 'neon');

        $page->call('resetAll')->assertSet('style', 'glass')->assertDispatched('style-changed', style: 'glass');
        $this->assertNull($user->fresh()->pref('style'));
    }

    public function test_the_styles_have_words_in_both_languages_and_css_in_the_bundle(): void
    {
        $css = file_get_contents(resource_path('css/styles.css'));
        foreach (Styles::KEYS as $key) {
            foreach (['en', 'el'] as $locale) {
                $this->assertNotSame('', trans("appearance.styles.$key.name", [], $locale));
                $this->assertNotSame("appearance.styles.$key.name", trans("appearance.styles.$key.name", [], $locale));
            }
            if ($key !== 'glass') {
                $this->assertStringContainsString("html[data-style='$key']", $css, "$key has no CSS");
                $this->assertStringContainsString("data-preview='$key'", $css, "$key has no preview");
            }
        }
    }

    public function test_the_home_greeting_carries_the_illustrated_headers_for_pastel_and_cartoon_to_show(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 14:30:00', 'UTC')); // 16:30 in Athens: the sun sets at 17:20, so the picture is already evening
        $user = $this->makeUser(['employee'], ['locale' => 'en']);

        $html = $this->actingAs($user)->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('class="home-hero', $html);
        $this->assertStringContainsString('data-part="evening"', $html, 'the picture follows the sun');
        $this->assertStringContainsString('Good afternoon', $html, 'the greeting follows the clock');
        $this->assertStringContainsString('class="dusk"', $html, 'the Pastel landscape');
        $this->assertStringContainsString('class="skyline"', $html, 'the Cartoon skyline');
        foreach (['Follow the sun', 'Morning', 'Afternoon', 'Evening', 'Night'] as $label) {
            $this->assertStringContainsString('aria-label="'.$label.'"', $html);
        }
        $this->assertSame(5, substr_count($html, 'wire:click="setScene('), 'the sun, and four hours to look at');
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }
}
