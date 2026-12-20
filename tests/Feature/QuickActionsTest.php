<?php

namespace Tests\Feature;

use App\Livewire\Assets\Overview;
use App\Livewire\Rooms\Find;
use App\Models\Board;
use App\Models\Reminder;
use App\Models\Todo;
use App\Models\User;
use App\Services\QuickActions\When;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Typing a sentence in the ⌘K box: reading days and times in English and Greek, and what each sentence would do. */
class QuickActionsTest extends TestCase
{
    use RefreshDatabase;

    /** Sunday 20 December 2026, 14:10 in Athens. */
    private function now(): CarbonImmutable
    {
        return CarbonImmutable::create(2026, 12, 20, 14, 10, 0, 'Europe/Athens');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->travelTo($this->now());
    }

    private function person(array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en']);
    }

    private function ask(User $user, string $line)
    {
        return $this->actingAs($user)->getJson('/palette/actions?q='.urlencode($line));
    }

    private function actionIds(User $user, string $line): array
    {
        return collect($this->ask($user, $line)->assertOk()->json('actions'))->pluck('id')->all();
    }

    // ── Reading days and times ──────────────────────────────────────────────────────────────

    #[DataProvider('phrases')]
    public function test_days_and_times_are_read_in_english_and_greek(string $line, string $text, ?string $date, ?string $time, ?string $until = null): void
    {
        $r = When::parse($line, $this->now());

        $this->assertSame($text, $r['text'], 'text of: '.$line);
        $this->assertSame($date, $r['date'], 'date of: '.$line);
        $this->assertSame($time, $r['time'], 'time of: '.$line);
        $this->assertSame($until, $r['until'], 'until of: '.$line);
    }

    public static function phrases(): array
    {
        return [
            'tomorrow with a time' => ['call Maria tomorrow 15:30', 'call Maria', '2026-12-21', '15:30'],
            'a weekday in Greek' => ['κλήση στη Μαρία την Παρασκευή', 'κλήση στη Μαρία', '2026-12-25', null],
            'in hours' => ['stretch in 2h', 'stretch', '2026-12-20', '16:10'],
            'in minutes in Greek' => ['πάρε τηλέφωνο σε 30 λεπτά', 'πάρε τηλέφωνο', '2026-12-20', '14:40'],
            'a range' => ['standup 9:30-10:15', 'standup', null, '09:30', '10:15'],
            'am/pm' => ['send report friday at 3pm', 'send report', '2026-12-25', '15:00'],
            'office hours: at 4 is the afternoon' => ['dentist next mon at 4', 'dentist', '2026-12-21', '16:00'],
            'at 10 stays morning' => ['dentist tomorrow at 10', 'dentist', '2026-12-21', '10:00'],
            'Greek with accents and στις' => ['αγορά γάλα αύριο στις 10', 'αγορά γάλα', '2026-12-21', '10:00'],
            'Greek in capitals without accents' => ['ΣΥΝΑΝΤΗΣΗ ΜΕΘΑΥΡΙΟ', 'ΣΥΝΑΝΤΗΣΗ', '2026-12-22', null],
            'a date' => ['Ραντεβού 24/12 στις 11:00', 'Ραντεβού', '2026-12-24', '11:00'],
            'an ISO date' => ['call 2026-12-31', 'call', '2026-12-31', null],
            'a date already past this year means next year' => ['party 05/01', 'party', '2027-01-05', null],
            'tonight' => ['tonight movie', 'movie', '2026-12-20', '20:00'],
            'the coming weekday, never today' => ['pay bill on sunday', 'pay bill', '2026-12-27', null],
            'nothing to read' => ['buy milk', 'buy milk', null, null],
            'a word that merely looks like a day' => ['we sat down in the sun', 'we sat down in the sun', null, null],
            'a price is not a time' => ['buy milk 1.50', 'buy milk 1.50', null, null],
            'an impossible time stays text' => ['room 25:99', 'room 25:99', null, null],
        ];
    }

    // ── What a line would do ───────────────────────────────────────────────────────────────

    public function test_a_plain_search_does_nothing_and_a_guest_cannot_ask(): void
    {
        $me = $this->person();
        $this->assertSame([], $this->actionIds($me, 'equipment'));
        $this->assertSame([], $this->actionIds($me, 'todo'), 'a verb without anything after it is still a search');
        $this->assertSame([], $this->actionIds($me, ''));

        auth()->logout();
        $this->getJson('/palette/actions?q=todo+x')->assertUnauthorized();
        $this->postJson('/palette/run', ['q' => 'todo x', 'id' => 'todo'])->assertUnauthorized();
    }

    public function test_todo_is_previewed_and_created_with_its_day(): void
    {
        $me = $this->person();

        $action = $this->ask($me, 'todo call Maria tomorrow')->assertOk()->json('actions.0');
        $this->assertSame('todo', $action['id']);
        $this->assertSame('Add to-do: call Maria', $action['label']);
        $this->assertSame('due tomorrow', $action['hint']);
        $this->assertTrue($action['run']);
        $this->assertStringContainsString('<svg', $action['svg']);
        $this->assertSame(0, Todo::count(), 'previewing creates nothing');

        $this->postJson('/palette/run', ['q' => 'todo call Maria tomorrow', 'id' => 'todo'])->assertOk()->assertJsonPath('message', 'Added to your to-dos: call Maria');
        $todo = Todo::firstOrFail();
        $this->assertSame([$me->id, 'call Maria', '2026-12-21'], [$todo->user_id, $todo->title, $todo->due_on->format('Y-m-d')]);
    }

    public function test_greek_verbs_work_with_or_without_accents(): void
    {
        $me = $this->person();
        foreach (['εργασία να πάρω γάλα αύριο', 'εργασια να παρω γαλα αυριο', 'ΕΡΓΑΣΙΑ να πάρω γάλα αύριο'] as $line) {
            $this->assertSame(['todo'], $this->actionIds($me, $line), $line);
        }
        $this->postJson('/palette/run', ['q' => 'εργασία να πάρω γάλα αύριο', 'id' => 'todo'])->assertOk();
        $this->assertSame('να πάρω γάλα', Todo::firstOrFail()->title);
    }

    public function test_reminder_needs_a_moment_and_sets_it_in_company_time(): void
    {
        $me = $this->person();

        $needs = $this->ask($me, 'remind me to call Maria')->json('actions.0');
        $this->assertFalse($needs['run']);
        $this->postJson('/palette/run', ['q' => 'remind me to call Maria', 'id' => 'remind'])->assertStatus(422);
        $this->assertSame(0, Reminder::count());

        $this->postJson('/palette/run', ['q' => 'remind me to call Maria tomorrow 9:30', 'id' => 'remind'])->assertOk();
        $reminder = Reminder::firstOrFail();
        $this->assertSame('call Maria', $reminder->title);
        // 09:30 in Athens (UTC+2 in winter) is 07:30 UTC
        $this->assertSame('2026-12-21 07:30', $reminder->remind_at->format('Y-m-d H:i'));
        $this->assertFalse($reminder->send_email);
    }

    public function test_a_reminder_time_that_has_passed_today_means_tomorrow_and_a_day_alone_means_nine(): void
    {
        $me = $this->person();
        $this->actingAs($me);
        $this->postJson('/palette/run', ['q' => 'remind stretch at 13:00', 'id' => 'remind'])->assertOk(); // 14:10 now
        $this->postJson('/palette/run', ['q' => 'remind sign contract friday', 'id' => 'remind'])->assertOk();
        $this->postJson('/palette/run', ['q' => 'remind drink water in 45 min', 'id' => 'remind'])->assertOk();

        $at = Reminder::orderBy('id')->get()->map(fn ($r) => $r->remind_at->setTimezone('Europe/Athens')->format('Y-m-d H:i'))->all();
        $this->assertSame(['2026-12-21 13:00', '2026-12-25 09:00', '2026-12-20 14:55'], $at);
    }

    public function test_the_server_rereads_the_line_so_the_browser_cannot_choose_what_is_created(): void
    {
        $me = $this->person();
        $this->actingAs($me);
        $this->postJson('/palette/run', ['q' => 'todo harmless', 'id' => 'board'])->assertStatus(422);
        $this->postJson('/palette/run', ['q' => 'just searching', 'id' => 'todo'])->assertStatus(422);
        $this->postJson('/palette/run', ['q' => 'todo harmless', 'id' => 'theme:dark'])->assertStatus(422);
        $this->assertSame([0, 0, 0], [Todo::count(), Board::count(), $me->fresh()->theme === 'dark' ? 1 : 0]);
    }

    public function test_find_a_room_opens_the_search_already_filled_in(): void
    {
        $me = $this->person();
        $this->assertSame([], $this->actionIds($me, 'room 12'), 'a room number is a search');

        $action = $this->ask($me, 'room tomorrow 14:15-15:20')->json('actions.0');
        $this->assertSame('room', $action['id']);
        $this->assertStringContainsString('date=2026-12-21', $action['url']);
        // the search offers half hours: rounded outwards
        $this->assertStringContainsString('start=14%3A00', $action['url']);
        $this->assertStringContainsString('end=15%3A30', $action['url']);

        $this->actingAs($me);
        Livewire::withQueryParams(['date' => '2026-12-21', 'start' => '14:00', 'end' => '15:30'])->test(Find::class)
            ->assertSet('date', '2026-12-21')->assertSet('start', '14:00')->assertSet('end', '15:30');
        Livewire::withQueryParams(['date' => '2026-12-21', 'start' => 'garbage', 'end' => 'x'])->test(Find::class)->assertOk();
    }

    public function test_new_board_creates_a_personal_blank_board_and_opens_it(): void
    {
        $me = $this->person();
        $done = $this->actingAs($me)->postJson('/palette/run', ['q' => 'new board Q1 planning', 'id' => 'board'])->assertOk()->json();

        $board = Board::firstOrFail();
        $this->assertSame(['Q1 planning', Board::PERSONAL, $me->id], [$board->title, $board->scope, $board->owner_id]);
        $this->assertSame(route('boards.show', $board), $done['url']);
    }

    public function test_take_and_return_open_equipment_with_the_search_filled_in(): void
    {
        $me = $this->person();
        $take = $this->ask($me, 'take laptop')->json('actions.0');
        $this->assertSame('take', $take['id']);
        $this->assertStringContainsString('q=laptop', $take['url']);
        $this->assertSame(['return'], $this->actionIds($me, 'return laptop'));

        $this->actingAs($me);
        Livewire::withQueryParams(['q' => 'laptop'])->test(Overview::class)->assertSet('q', 'laptop');
    }

    public function test_settings_can_be_switched_by_typing_their_name(): void
    {
        $me = $this->person();
        $this->assertSame(['theme:dark'], $this->actionIds($me, 'dark'));
        $this->assertSame(['theme:light'], $this->actionIds($me, 'θεμα φωτεινο'));
        $this->assertSame(['style:pastel'], $this->actionIds($me, 'style pastel'));
        $this->assertSame(['style:glass'], $this->actionIds($me, 'liquid glass'));
        $this->assertSame(['locale:el'], $this->actionIds($me, 'language el'));
        $this->assertSame([], $this->actionIds($me, 'language xx'));

        $this->postJson('/palette/run', ['q' => 'dark', 'id' => 'theme:dark'])->assertOk()->assertJsonPath('reload', true);
        $this->assertSame('dark', $me->fresh()->theme);

        $this->postJson('/palette/run', ['q' => 'cartoon', 'id' => 'style:cartoon'])->assertOk();
        $this->assertSame('cartoon', $me->fresh()->pref('style'));

        $this->postJson('/palette/run', ['q' => 'greek', 'id' => 'locale:el'])->assertOk();
        $this->assertSame('el', $me->fresh()->locale);
    }

    public function test_people_are_only_offered_what_they_may_do(): void
    {
        $noPlanner = $this->person([]);
        $this->assertSame([], $this->actionIds($noPlanner, 'todo call Maria'));
        $this->assertSame([], $this->actionIds($noPlanner, 'new board Plans'));
        $this->assertSame([], $this->actionIds($noPlanner, 'take laptop'));
        $this->postJson('/palette/run', ['q' => 'todo call Maria', 'id' => 'todo'])->assertStatus(422);
        $this->assertSame(0, Todo::count());
    }

    public function test_the_todo_limit_and_overlong_lines_are_respected(): void
    {
        $me = $this->person();
        Todo::insert(array_map(fn ($i) => ['user_id' => $me->id, 'title' => "t$i", 'created_at' => now(), 'updated_at' => now()], range(1, 500)));
        $this->actingAs($me)->postJson('/palette/run', ['q' => 'todo one more', 'id' => 'todo'])->assertStatus(422);
        $this->assertSame(500, Todo::count());

        $this->actingAs($me)->getJson('/palette/actions?q='.str_repeat('a', 301))->assertStatus(422);
    }

    public function test_the_palette_hands_the_browser_the_words_that_start_an_action(): void
    {
        $this->actingAs($this->person())->get('/')->assertOk()->assertSee('\\u0022words\\u0022', false)->assertSee('dark mode', false);
        auth()->logout();
        $this->get('/login')->assertOk()->assertDontSee('\\u0022words\\u0022', false);
    }
}
