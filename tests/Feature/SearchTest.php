<?php

namespace Tests\Feature;

use App\Livewire\People\Index as People;
use App\Models\Asset;
use App\Models\Board;
use App\Models\Department;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\Todo;
use App\Models\User;
use App\Services\Search\Search;
use App\Services\Visitors\Visitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/** ⌘K finds colleagues, rooms, equipment, boards, visitors and my own to-dos, and only what I may see. */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        Cache::flush();
    }

    private function me(array $roles = ['employee'], array $over = []): User
    {
        return $this->makeUser($roles, $over + ['locale' => 'en', 'name' => 'Searching Sam']);
    }

    private function find(User $user, string $q): array
    {
        return collect($this->actingAs($user)->getJson('/palette/search?q='.urlencode($q))->assertOk()->json('results'))->all();
    }

    private function labels(User $user, string $q): array
    {
        return collect($this->find($user, $q))->pluck('label')->all();
    }

    // ── Colleagues ────────────────────────────────────────────────────────────────────

    public function test_colleagues_are_found_by_name_job_department_or_email_in_any_order(): void
    {
        $maria = $this->makeUser(['employee'], ['name' => 'Μαρία Νικολάου', 'job_title' => 'Internal Auditor', 'email' => 'maria.n@company.example']);
        $maria->departments()->attach(Department::where('key', 'quality')->first());
        $me = $this->me();

        foreach (['Μαρία', 'μαρια', 'ΜΑΡΙΑ νικολαου', 'νικολάου μαρία', 'auditor', 'maria.n@', 'audit quality'] as $typed) {
            $this->assertContains('Μαρία Νικολάου', $this->labels($me, $typed), $typed);
        }
        $found = collect($this->find($me, 'Μαρία'))->firstWhere('label', 'Μαρία Νικολάου');
        $this->assertStringContainsString('Internal Auditor', $found['hint']);
        $this->assertSame(route('people.index', ['q' => 'Μαρία Νικολάου']), $found['url']);
        $this->assertStringContainsString('<svg', $found['svg']);
        $this->assertNotContains('Μαρία Νικολάου', $this->labels($me, 'zebra'));
    }

    public function test_inactive_people_and_people_without_the_right_to_browse_are_left_out(): void
    {
        $this->makeUser(['employee'], ['name' => 'Gone Gary', 'is_active' => false]);
        $me = $this->me();
        $this->assertSame([], $this->labels($me, 'Gone Gary'));

        // a role that may not browse the directory gets no colleagues, and no page
        $role = Role::create(['key' => 'kiosk', 'name' => ['en' => 'Kiosk'], 'is_system' => false]);
        $nobody = $this->makeUser([], ['locale' => 'en', 'name' => 'Nobody Nick']);
        $nobody->assignRole($role);
        $this->makeUser(['employee'], ['name' => 'Findable Fay']);
        $this->assertSame([], $this->labels($nobody, 'Findable'));
        $this->actingAs($nobody)->get('/people')->assertForbidden();
        $this->assertContains('Findable Fay', $this->labels($me, 'Findable'));
    }

    public function test_the_colleagues_page_lists_filters_and_pages(): void
    {
        $quality = Department::where('key', 'quality')->first();
        foreach (range(1, 30) as $i) {
            $u = $this->makeUser(['employee'], ['name' => sprintf('Person %02d', $i), 'job_title' => $i % 2 ? 'Odd role' : 'Even role']);
            if ($i <= 3) {
                $u->departments()->attach($quality);
            }
        }
        $this->actingAs($this->me())->get('/people')->assertOk()->assertSee('Colleagues');

        Livewire::actingAs($this->me())->test(People::class)
            ->assertSee('Person 01')->assertDontSee('Person 30')->call('more')->assertSee('Person 30')
            ->set('q', 'even role')->assertSee('Person 02')->assertDontSee('Person 01')
            ->set('q', '')->set('department', 'quality')->assertSee('Person 03')->assertDontSee('Person 04');
    }

    // ── The other groups ──────────────────────────────────────────────────────────────

    public function test_rooms_and_equipment_are_found_with_what_matters_about_them(): void
    {
        $me = $this->me();
        $rooms = collect($this->find($me, 'boardroom'));
        $this->assertSame('Boardroom', $rooms->first()['label']);
        $this->assertStringContainsString('Room', $rooms->first()['hint']);
        $this->assertStringContainsString('/rooms?room=', $rooms->first()['url']);

        $laptop = Asset::where('key', 'lt-001')->first();
        $hit = collect($this->find($me, 'LT-001'))->first();
        $this->assertStringContainsString('LT-001', $hit['label']);
        $this->assertSame('Free', $hit['hint']);
        $this->assertStringContainsString('q=LT-001', $hit['url']);
        $this->assertContains($laptop->name.' · LT-001', $this->labels($me, $laptop->code), 'the sticker code finds it too');
    }

    public function test_equipment_search_needs_the_right_to_see_equipment(): void
    {
        $role = Role::create(['key' => 'nogear', 'name' => ['en' => 'No gear'], 'is_system' => false]);
        $person = $this->makeUser([], ['locale' => 'en', 'name' => 'Gearless Gus']);
        $person->assignRole($role);
        $this->assertSame([], array_filter($this->labels($person, 'LT-001'), fn ($l) => str_contains($l, 'LT-001')));
    }

    public function test_boards_are_found_only_when_they_are_visible_to_me(): void
    {
        $owner = $this->me(['employee'], ['name' => 'Owner Olga']);
        $mk = fn (string $t, string $scope, array $o = []) => Board::create($o + ['title' => $t, 'scope' => $scope, 'owner_id' => $owner->id, 'members_can_edit' => false, 'rev' => 1]);
        $mk('Roadmap company', Board::EVERYONE);
        $mk('Roadmap private', Board::PERSONAL);
        $mk('Roadmap archived', Board::EVERYONE, ['archived_at' => now()]);
        $reader = $this->me(['employee'], ['name' => 'Reader Rita']);

        $this->assertSame(['Roadmap company'], $this->labels($reader, 'roadmap'));
        $this->assertEqualsCanonicalizing(['Roadmap company', 'Roadmap private'], $this->labels($owner, 'roadmap'));
    }

    public function test_visitors_are_found_by_their_host_and_by_the_front_desk_only(): void
    {
        $hannah = $this->me(['employee'], ['name' => 'Host Hannah']);
        $other = $this->me(['employee'], ['name' => 'Other Olga']);
        app(Visitors::class)->register($hannah, ['name' => 'Vera Visitor', 'company' => 'ACME', 'expected_on' => now('Europe/Athens')->format('Y-m-d'), 'expected_time' => '11:00']);
        $desk = $this->makeUser(['reception'], ['locale' => 'en', 'name' => 'Desk Dora']);

        $this->assertSame(['Vera Visitor · ACME'], $this->labels($hannah, 'vera'));
        $this->assertSame([], $this->labels($other, 'vera'), 'not somebody else\'s visitor');
        $this->assertSame(['Vera Visitor · ACME'], $this->labels($desk, 'acme'));
        $this->assertStringContainsString('/visitors/desk', collect($this->find($desk, 'vera'))->first()['url']);
        $this->assertStringContainsString('11:00', collect($this->find($hannah, 'vera'))->first()['hint']);
    }

    public function test_my_own_todos_and_reminders_are_found_and_nobody_elses(): void
    {
        $me = $this->me();
        $other = $this->me(['employee'], ['name' => 'Other Omar']);
        Todo::create(['user_id' => $me->id, 'title' => 'Renew the lease']);
        Todo::create(['user_id' => $other->id, 'title' => 'Renew the passport']);
        Todo::create(['user_id' => $me->id, 'title' => 'Renew old thing', 'done_at' => now()]);
        Reminder::create(['user_id' => $me->id, 'title' => 'Renew insurance call', 'remind_at' => now()->addDay(), 'send_email' => false]);

        $this->assertEqualsCanonicalizing(['Renew the lease', 'Renew insurance call'], $this->labels($me, 'renew'));
        $this->assertSame(['Renew the passport'], $this->labels($other, 'renew'));
    }

    // ── How it behaves ────────────────────────────────────────────────────────────────

    public function test_one_letter_and_empty_searches_find_nothing_and_every_word_must_match(): void
    {
        $this->makeUser(['employee'], ['name' => 'Alexandra Papadaki', 'job_title' => 'Accountant']);
        $me = $this->me();

        $this->assertSame([], $this->labels($me, ''));
        $this->assertSame([], $this->labels($me, 'a'));
        $this->assertSame(['Alexandra Papadaki'], $this->labels($me, 'alex acc'));
        $this->assertSame([], $this->labels($me, 'alex nurse'));
    }

    public function test_a_group_gives_at_most_five_best_matches_first(): void
    {
        foreach (range(1, 9) as $i) {
            $this->makeUser(['employee'], ['name' => "Zed Bravo $i"]);
        }
        $this->makeUser(['employee'], ['name' => 'Anna Zedekiah']);
        $found = $this->labels($this->me(), 'zed');

        $this->assertCount(5, array_filter($found, fn ($l) => str_contains($l, 'Zed')));
        $this->assertStringStartsWith('Zed Bravo', $found[0], 'names that start with it come before names that contain it');
    }

    public function test_special_characters_are_just_text_and_guests_cannot_search(): void
    {
        $me = $this->me();
        $this->assertSame([], $this->labels($me, "%' OR 1=1 --"));
        $this->assertSame([], $this->labels($me, '_%_'));
        $this->assertSame(['a' => 1], ['a' => count($this->find($me, str_repeat('x', 119)) ?: [1])]);

        auth()->logout();
        $this->getJson('/palette/search?q=maria')->assertUnauthorized();
        $this->getJson('/palette/search?q='.str_repeat('a', 121))->assertUnauthorized();
        $this->actingAs($me)->getJson('/palette/search?q='.str_repeat('a', 121))->assertStatus(422);
    }

    public function test_the_service_can_be_used_directly(): void
    {
        $this->makeUser(['employee'], ['name' => 'Direct Dana']);
        $found = app(Search::class)->find($this->me(), 'direct dana');

        $this->assertSame('people', $found[0]['group']);
        $this->assertSame([], app(Search::class)->find($this->me(['employee'], ['is_active' => false]), 'direct dana'));
    }
}
