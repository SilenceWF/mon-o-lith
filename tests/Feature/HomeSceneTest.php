<?php

namespace Tests\Feature;

use App\Livewire\Home;
use App\Models\User;
use App\Support\Settings;
use App\Support\SunScene;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The illustrated home header follows the real sun where the company is, or the scene a person picked (which is remembered). */
class HomeSceneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo(); // Europe/Athens
    }

    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Europe/Athens');
    }

    public function test_the_picture_turns_with_the_seasons(): void
    {
        $sun = app(SunScene::class);

        // 14 December: sunrise 07:31, noon 12:19, sunset 17:07 (dusk ends 17:35): evening is the last hour and a half of daylight
        $this->assertSame(
            ['night', 'night', 'morning', 'morning', 'afternoon', 'afternoon', 'evening', 'evening', 'night'],
            array_map(fn ($t) => $sun->part($this->at("2026-12-14 $t")), ['05:00', '06:40', '08:00', '11:59', '12:30', '15:30', '16:00', '17:20', '18:30']),
        );

        // 21 June: sunrise 06:01, noon 13:26, sunset 20:52 (dusk ends 21:22): the afternoon lasts until 19:22
        $this->assertSame(
            ['night', 'morning', 'afternoon', 'afternoon', 'evening', 'evening', 'night'],
            array_map(fn ($t) => $sun->part($this->at("2026-06-21 $t")), ['04:30', '08:00', '14:00', '18:30', '19:45', '21:10', '22:30']),
        );
    }

    public function test_the_greeting_still_follows_the_clock(): void
    {
        $sun = app(SunScene::class);
        $this->assertSame('afternoon', $sun->clockPart($this->at('2026-12-14 16:30')));
        $this->assertSame('evening', $sun->clockPart($this->at('2026-12-14 19:30')));
        $this->assertSame('night', $sun->clockPart($this->at('2026-12-14 03:00')));
        $this->assertSame('morning', $sun->clockPart($this->at('2026-12-14 08:00')));
    }

    public function test_where_the_company_is_comes_from_the_pack_or_its_timezone(): void
    {
        $sun = app(SunScene::class);
        [$lat, $lng] = $sun->location();
        $this->assertEqualsWithDelta(37.98, $lat, 0.5, 'Europe/Athens is Athens');
        $this->assertEqualsWithDelta(23.7, $lng, 0.5);

        app(Settings::class)->set('location', ['latitude' => 51.5, 'longitude' => -0.12]);
        $this->assertSame([51.5, -0.12], $sun->location());

        app(Settings::class)->set('location', ['latitude' => 'north', 'longitude' => null]);
        $this->assertEqualsWithDelta(37.98, $sun->location()[0], 0.5, 'nonsense is ignored');
    }

    public function test_in_the_polar_summer_it_falls_back_to_the_clock(): void
    {
        app(Settings::class)->set('location', ['latitude' => 78.2, 'longitude' => 15.6]); // Svalbard: no sunset in June
        $sun = app(SunScene::class);

        $this->assertSame('afternoon', $sun->part($this->at('2026-06-21 14:00')));
        $this->assertSame('morning', $sun->part($this->at('2026-06-21 09:00')));
    }

    public function test_a_chosen_scene_is_remembered_by_the_person_and_auto_forgets_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 09:00:00', 'UTC')); // 11:00 in Athens: morning
        $user = $this->makeUser(['employee'], ['locale' => 'en']);

        $this->actingAs($user)->get('/')->assertSee('data-part="morning"', false);

        Livewire::actingAs($user)->test(Home::class)->assertSet('scene', 'auto')->call('setScene', 'night')->assertSet('scene', 'night')->assertSeeHtml('data-part="night"');
        $this->assertSame('night', $user->fresh()->pref('home.scene'));

        // the next visit, even on another device: still the night
        $this->actingAs($user)->get('/')->assertSee('data-part="night"', false);

        Livewire::actingAs($user)->test(Home::class)->assertSet('scene', 'night')->call('setScene', 'auto')->assertSeeHtml('data-part="morning"');
        $this->assertNull($user->fresh()->pref('home.scene'));
        $this->actingAs($user)->get('/')->assertSee('data-part="morning"', false);
    }

    public function test_nonsense_is_not_remembered(): void
    {
        $user = $this->makeUser(['employee'], ['locale' => 'en']);
        $user->setPref('home.scene', 'tornado');

        Livewire::actingAs($user)->test(Home::class)->assertSet('scene', 'auto')->call('setScene', '<script>')->assertSet('scene', 'auto');
        $this->assertSame('tornado', $user->fresh()->pref('home.scene'), 'a bad request changes nothing');
    }

    public function test_a_visitor_keeps_the_choice_for_the_session_only(): void
    {
        Livewire::test(Home::class)->call('setScene', 'evening')->assertSeeHtml('data-part="evening"');
        $this->assertSame('evening', session('home.scene'));
        $this->assertSame(0, User::whereNotNull('preferences')->count());
    }
}
