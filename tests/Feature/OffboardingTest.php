<?php

namespace Tests\Feature;

use App\Livewire\Admin\Privacy as PrivacyPage;
use App\Livewire\Admin\Users;
use App\Models\Asset;
use App\Models\Board;
use App\Models\User;
use App\Services\Assets\Equipment;
use App\Services\Privacy\Offboarding;
use App\Services\Rooms\Bookings;
use App\Services\Visitors\Visitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The leaver checklist: what a person who goes still holds, shown before anyone is anonymised. */
class OffboardingTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function leaver(string $name = 'Leaving Larry'): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name]);
    }

    private function holdSomething(User $user): void
    {
        app(Equipment::class)->take($user, Asset::where('key', 'lt-001')->firstOrFail(), ['purpose' => 'Work']);
        app(Equipment::class)->take($user, Asset::where('key', 'car-01')->firstOrFail(), ['purpose' => 'Delivery', 'fuel' => 'full']);
        app(Visitors::class)->register($user, ['name' => 'Vera Visitor', 'company' => 'ACME', 'expected_on' => '2026-12-15']);
        app(Bookings::class)->create($user, $this->input($this->room('room-2a'), ['title' => 'Route planning', 'date' => '2026-12-15']));
        Board::create(['title' => 'Team plan', 'scope' => Board::EVERYONE, 'owner_id' => $user->id, 'members_can_edit' => false, 'rev' => 1]);
    }

    public function test_it_lists_what_a_person_still_holds_and_what_needs_action(): void
    {
        $user = $this->leaver();
        $this->holdSomething($user);

        $items = collect(app(Offboarding::class)->for($user))->keyBy('key');

        $this->assertSame(['equipment', 'visitors', 'bookings', 'boards'], $items->keys()->all());
        $this->assertSame(2, $items['equipment']['count']);
        $this->assertEqualsCanonicalizing([Asset::where('key', 'lt-001')->value('name'), Asset::where('key', 'car-01')->value('name')], $items['equipment']['names']);
        $this->assertSame(['Vera Visitor · ACME'], $items['visitors']['names']);
        $this->assertSame(['Route planning'], $items['bookings']['names']);
        $this->assertSame(['Team plan'], $items['boards']['names']);
        $this->assertSame([true, true, true, false], $items->pluck('todo')->all(), 'boards are for information only');
        $this->assertTrue(Offboarding::needsAction($items->values()->all()));
        $this->assertStringContainsString('2 items on loan', Offboarding::sentence($items->values()->all()));
        $this->assertStringNotContainsString('shared board', Offboarding::sentence($items->values()->all()), 'only what needs action by default');
    }

    public function test_what_is_finished_or_private_is_not_listed(): void
    {
        $user = $this->leaver();
        $loan = app(Equipment::class)->take($user, Asset::where('key', 'lt-001')->firstOrFail(), ['purpose' => 'Work']);
        app(Equipment::class)->giveBack($user, $loan);
        $arrived = app(Visitors::class)->register($user, ['name' => 'Already Here', 'expected_on' => '2026-12-14']);
        app(Visitors::class)->checkIn($this->makeUser(['reception']), $arrived);
        $cancelled = app(Visitors::class)->register($user, ['name' => 'Cancelled Carl', 'expected_on' => '2026-12-16']);
        app(Visitors::class)->cancel($user, $cancelled);
        $booking = app(Bookings::class)->create($user, $this->input($this->room('room-2a'), ['title' => 'Cancelled meeting', 'date' => '2026-12-17']))->first();
        app(Bookings::class)->cancel($user, $booking);
        Board::create(['title' => 'My notes', 'scope' => Board::PERSONAL, 'owner_id' => $user->id, 'members_can_edit' => false, 'rev' => 1]);
        Board::create(['title' => 'Old plan', 'scope' => Board::EVERYONE, 'owner_id' => $user->id, 'members_can_edit' => false, 'rev' => 1, 'archived_at' => now()]);

        $this->assertSame([], app(Offboarding::class)->for($user));
        $this->assertFalse(Offboarding::needsAction([]));
    }

    public function test_it_shows_only_that_persons_things_and_long_lists_are_cut(): void
    {
        $larry = $this->leaver();
        $olga = $this->leaver('Other Olga');
        for ($i = 1; $i <= 6; $i++) {
            app(Visitors::class)->register($larry, ['name' => "Visitor $i", 'expected_on' => '2026-12-15']);
        }
        app(Visitors::class)->register($olga, ['name' => 'Olgas visitor', 'expected_on' => '2026-12-15']);

        $map = app(Offboarding::class)->forMany(collect([$larry, $olga, $this->leaver('Nothing Nick')]));

        $this->assertSame(6, $map[$larry->id][0]['count']);
        $this->assertCount(5, $map[$larry->id][0]['names']);
        $this->assertSame('…', $map[$larry->id][0]['names'][4]);
        $this->assertSame(['Olgas visitor'], $map[$olga->id][0]['names']);
        $this->assertSame([], $map[array_key_last($map)]);
    }

    public function test_the_privacy_page_shows_the_checklist_and_warns_before_anonymising(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $busy = $this->leaver('Busy Betty');
        $this->holdSomething($busy);
        $busy->update(['is_active' => false]);
        $free = $this->leaver('Free Fred');
        $free->update(['is_active' => false]);

        $page = Livewire::actingAs($admin)->test(PrivacyPage::class);
        $page->assertSee('Busy Betty')->assertSee('2 items on loan')->assertSee('To hand over')->assertSee('Route planning')
            ->assertSee('1 shared board')->assertSee('For your information')->assertSee('Nothing to hand over.')
            ->assertSee('still holds something');
        $html = $page->html();
        $this->assertStringContainsString('Busy Betty still holds something: 2 items on loan', html_entity_decode($html));
        $this->assertSame(1, substr_count($html, 'Nothing to hand over.'), 'only the person with nothing to hand over');
    }

    public function test_deactivating_somebody_says_what_is_left_to_hand_over(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $busy = $this->leaver('Busy Betty');
        $this->holdSomething($busy);
        $free = $this->leaver('Free Fred');

        Livewire::actingAs($admin)->test(Users::class)->call('toggleActive', $busy->id)
            ->assertDispatched('toast', fn ($name, $params) => str_contains($params['text'], 'Still to hand over: 2 items on loan'));
        Livewire::actingAs($admin)->test(Users::class)->call('toggleActive', $free->id)
            ->assertDispatched('toast', fn ($name, $params) => ! str_contains($params['text'], 'hand over'));
    }

    public function test_the_checklist_texts_exist_in_greek_with_the_same_plural_forms(): void
    {
        app()->setLocale('el');
        $this->assertSame('2 αντικείμενα σε δανεισμό', trans_choice('privacy.offboarding.item.equipment', 2, ['count' => 2]));
        $this->assertSame('1 κοινός πίνακας', trans_choice('privacy.offboarding.item.boards', 1, ['count' => 1]));
    }
}
