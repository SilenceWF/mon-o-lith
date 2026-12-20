<?php

namespace Tests\Feature;

use App\Livewire\Boards\FeedWidget;
use App\Livewire\Boards\Index;
use App\Livewire\Boards\Show;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardElement;
use App\Models\BoardMember;
use App\Models\HubApp;
use App\Models\Role;
use App\Models\User;
use App\Services\Boards\BoardAccess;
use App\Services\Boards\Boards;
use App\Services\Boards\BoardSync;
use App\Services\Boards\BoardTemplates;
use App\Services\Boards\ElementSchema;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class BoardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function person(array $roles = ['employee'], ?string $department = null): User
    {
        $user = $this->makeUser($roles, ['locale' => 'en']);
        if ($department) {
            $user->departments()->attach($this->department($department));
        }

        return $user->fresh();
    }

    private function board(User $owner, string $scope = 'personal', array $over = []): Board
    {
        return Board::create($over + [
            'title' => 'Plan', 'scope' => $scope, 'owner_id' => $owner->id,
            'department_id' => $scope === 'department' ? $this->department('sales')->id : null,
            'members_can_edit' => false,
        ]);
    }

    private function sticky(string $id = 'sticky0001', array $over = []): array
    {
        return $over + ['id' => $id, 'type' => 'sticky', 'x' => 10, 'y' => 20, 'w' => 200, 'h' => 200, 'z' => 1, 'props' => ['text' => 'Hello', 'color' => 'yellow']];
    }

    private function sync(): BoardSync
    {
        return app(BoardSync::class);
    }

    // ── Who may do what ───────────────────────────────────────────────────────────────

    public function test_a_personal_board_is_for_its_owner_and_the_people_it_is_shared_with(): void
    {
        $owner = $this->person();
        $other = $this->person();
        $board = $this->board($owner);
        $access = app(BoardAccess::class);

        $this->assertSame(BoardAccess::OWNER, $access->level($owner, $board));
        $this->assertSame(BoardAccess::NONE, $access->level($other, $board));

        app(Boards::class)->share($board, $other, 'view');
        $this->assertSame(BoardAccess::VIEW, $access->level($other, $board));
        app(Boards::class)->share($board, $other, 'edit');
        $this->assertSame(BoardAccess::EDIT, $access->level($other, $board));
        app(Boards::class)->unshare($board, $other);
        $this->assertSame(BoardAccess::NONE, $access->level($other, $board));
    }

    public function test_a_department_board_is_open_to_that_department_and_editable_when_allowed(): void
    {
        $owner = $this->person(['employee'], 'sales');
        $mate = $this->person(['employee'], 'sales');
        $outsider = $this->person(['employee'], 'support');
        $board = $this->board($owner, 'department');
        $access = app(BoardAccess::class);

        $this->assertSame(BoardAccess::VIEW, $access->level($mate, $board));
        $this->assertSame(BoardAccess::NONE, $access->level($outsider, $board));

        $board->update(['members_can_edit' => true]);
        $this->assertSame(BoardAccess::EDIT, $access->level($mate, $board->fresh()));
        $this->assertSame(BoardAccess::NONE, $access->level($outsider, $board->fresh()));
    }

    public function test_a_board_for_everyone_is_readable_by_all_and_editable_only_by_those_given_the_right(): void
    {
        $publisher = $this->person(['manager']);
        $reader = $this->person();
        $helper = $this->person();
        $board = $this->board($publisher, 'everyone');
        $access = app(BoardAccess::class);

        $this->assertSame(BoardAccess::VIEW, $access->level($reader, $board));
        $this->assertFalse($access->canEdit($reader, $board));
        app(Boards::class)->share($board, $helper, 'edit');
        $this->assertTrue($access->canEdit($helper, $board));
        $this->assertFalse($access->canAdminister($helper, $board));

        $board->update(['members_can_edit' => true]);
        $this->assertTrue($access->canEdit($reader, $board->fresh()));
    }

    public function test_boards_manage_runs_department_and_company_boards_but_never_opens_a_personal_one(): void
    {
        $admin = $this->person(['admin']);
        $owner = $this->person();
        $personal = $this->board($owner);
        $company = $this->board($owner, 'everyone');
        $department = $this->board($owner, 'department');
        $access = app(BoardAccess::class);

        $this->assertSame(BoardAccess::NONE, $access->level($admin, $personal), 'personal boards are as private as to-dos');
        $this->assertTrue($access->canAdminister($admin, $company));
        $this->assertTrue($access->canAdminister($admin, $department));
    }

    public function test_a_department_manager_role_runs_only_that_departments_boards(): void
    {
        $lead = $this->person(['employee']);
        $role = Role::create(['key' => 'boards-lead', 'name' => ['en' => 'Boards lead']]);
        $role->setPermissions(['boards.manage']);
        $sales = $this->board($this->person(), 'department');
        $support = $this->board($this->person(), 'department', ['department_id' => $this->department('support')->id]);

        $lead->assignRole($role, $this->department('sales')); // boards.manage in Sales only
        $lead = $lead->fresh();
        $access = app(BoardAccess::class);
        $this->assertTrue($access->canAdminister($lead, $sales));
        $this->assertFalse($access->canAdminister($lead, $support));
    }

    public function test_an_archived_board_is_read_only_for_everybody(): void
    {
        $owner = $this->person();
        $board = $this->board($owner);
        app(Boards::class)->archive($board);

        $this->assertTrue(app(BoardAccess::class)->canView($owner, $board->fresh()));
        $this->assertFalse(app(BoardAccess::class)->canEdit($owner, $board->fresh()));
        $this->actingAs($owner)->postJson(route('boards.save', $board), ['since' => 0, 'ops' => [$this->sticky()]])->assertForbidden();
    }

    public function test_who_may_start_which_kind_of_board(): void
    {
        $access = app(BoardAccess::class);
        $employee = $this->person(['employee'], 'sales');
        $loner = $this->person(['employee']);
        $manager = $this->person(['manager'], 'sales');
        $auditor = $this->person(['auditor']);

        $this->assertTrue($access->canCreate($employee, 'personal'));
        $this->assertTrue($access->canCreate($employee, 'department', $this->department('sales')->id));
        $this->assertFalse($access->canCreate($employee, 'department', $this->department('support')->id));
        $this->assertFalse($access->canCreate($loner, 'department', $this->department('sales')->id));
        $this->assertFalse($access->canCreate($employee, 'everyone'));
        $this->assertTrue($access->canCreate($manager, 'everyone'));
        $this->assertFalse($access->canCreate($auditor, 'personal'));
        $this->assertTrue($auditor->hasPermission('boards.view'));
    }

    public function test_visible_boards_are_only_the_ones_a_person_may_open(): void
    {
        $me = $this->person(['employee'], 'sales');
        $other = $this->person(['employee'], 'support');
        $mine = $this->board($me);
        $theirs = $this->board($other);
        $shared = $this->board($other);
        BoardMember::create(['board_id' => $shared->id, 'user_id' => $me->id, 'role' => 'view']);
        $sales = $this->board($other, 'department');
        $support = $this->board($other, 'department', ['department_id' => $this->department('support')->id]);
        $company = $this->board($other, 'everyone');

        $ids = app(BoardAccess::class)->visibleTo($me)->pluck('id')->all();
        sort($ids);
        $expected = [$mine->id, $shared->id, $sales->id, $company->id];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertNotContains($theirs->id, $ids);
        $this->assertNotContains($support->id, $ids);
    }

    // ── Saving ────────────────────────────────────────────────────────────────────────

    public function test_saving_creates_elements_and_raises_the_revision_once_per_batch(): void
    {
        $user = $this->person();
        $board = $this->board($user);

        $r = $this->sync()->push($board, $user, [$this->sticky('aaaaaa01'), $this->sticky('aaaaaa02', ['x' => 400])]);
        $this->assertSame(['rev' => 1, 'applied' => 2, 'rejected' => []], $r);
        $this->assertSame(1, $board->fresh()->rev);
        $this->assertSame(2, BoardElement::where('board_id', $board->id)->count());

        $r = $this->sync()->push($board, $user, [$this->sticky('aaaaaa01', ['x' => 99])]);
        $this->assertSame(2, $r['rev']);
        $this->assertSame(99.0, BoardElement::where('eid', 'aaaaaa01')->value('x'));
        $this->assertSame(1, BoardElement::where('eid', 'aaaaaa02')->value('rev'), 'untouched elements keep their revision');
    }

    public function test_changes_since_a_revision_return_only_what_is_newer_and_what_was_removed(): void
    {
        $user = $this->person();
        $board = $this->board($user);
        $this->sync()->push($board, $user, [$this->sticky('aaaaaa01'), $this->sticky('aaaaaa02')]);
        $this->sync()->push($board, $user, [['id' => 'aaaaaa02', 'del' => true], $this->sticky('aaaaaa03')]);
        $board->refresh();

        $all = $this->sync()->changes($board, 0);
        $this->assertTrue($all['full']);
        $this->assertEqualsCanonicalizing(['aaaaaa01', 'aaaaaa03'], array_column($all['elements'], 'id'));

        $since1 = $this->sync()->changes($board, 1);
        $this->assertFalse($since1['full']);
        $this->assertSame(['aaaaaa03'], array_column($since1['elements'], 'id'));
        $this->assertSame(['aaaaaa02'], $since1['removed']);

        $this->assertSame(['full' => false, 'elements' => [], 'removed' => []], $this->sync()->changes($board, 2));
    }

    public function test_a_deleted_element_can_come_back_and_a_locked_one_resists(): void
    {
        $user = $this->person();
        $board = $this->board($user);
        $this->sync()->push($board, $user, [$this->sticky('aaaaaa01')]);
        $this->sync()->push($board, $user, [['id' => 'aaaaaa01', 'del' => true]]);
        $this->assertSame(0, count($this->sync()->snapshot($board)));

        $r = $this->sync()->push($board, $user, [$this->sticky('aaaaaa01', ['x' => 5])]);
        $this->assertSame(1, $r['applied'], 'undo of a delete');
        $this->assertCount(1, $this->sync()->snapshot($board));

        $this->sync()->push($board, $user, [$this->sticky('aaaaaa01', ['x' => 5, 'locked' => true])]);
        $r = $this->sync()->push($board, $user, [['id' => 'aaaaaa01', 'x' => 700]]);
        $this->assertSame(['aaaaaa01'], $r['rejected']);
        $r = $this->sync()->push($board, $user, [['id' => 'aaaaaa01', 'del' => true]]);
        $this->assertSame(['aaaaaa01'], $r['rejected']);
        $this->assertSame(5.0, BoardElement::where('eid', 'aaaaaa01')->value('x'));

        $r = $this->sync()->push($board, $user, [['id' => 'aaaaaa01', 'locked' => false, 'x' => 700]]);
        $this->assertSame(1, $r['applied'], 'unlocking, with a move, is allowed');
        $this->assertSame(700.0, BoardElement::where('eid', 'aaaaaa01')->value('x'));
    }

    public function test_whatever_the_browser_sends_is_cleaned(): void
    {
        $user = $this->person();
        $board = $this->board($user);

        $this->sync()->push($board, $user, [
            ['id' => 'evil0001', 'type' => 'sticky', 'x' => 1e12, 'y' => -1e12, 'w' => -5, 'h' => 'abc', 'z' => 'x', 'props' => [
                'text' => "<img src=x onerror=alert(1)>\x00hi", 'color' => 'url(javascript:alert(1))', 'fs' => 9999, 'script' => 'x', 'bold' => 1,
            ]],
            ['id' => 'evil0002', 'type' => 'script', 'x' => 0, 'y' => 0],
            ['id' => 'x', 'type' => 'sticky'],
            ['id' => 'evil0003', 'type' => 'line', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'props' => ['a' => ['x' => 0, 'y' => 0, 'id' => 'ok123456'], 'b' => ['x' => '5', 'y' => 5, 'id' => '../etc'], 'head' => 'rocket', 'color' => '#FFAA00']],
            ['id' => 'evil0004', 'type' => 'pen', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1, 'props' => ['pts' => array_merge(array_fill(0, 2000, [1, 2]), [['x' => 1]])]],
            ['id' => 'evil0005', 'type' => 'image', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'props' => ['file' => 'neverUploaded1']],
        ]);

        $s = BoardElement::where('eid', 'evil0001')->first();
        $this->assertSame(100000.0, $s->x);
        $this->assertSame(-100000.0, $s->y);
        $this->assertSame(0.0, $s->w);
        $this->assertSame(0, $s->z);
        $this->assertSame(['text' => '<img src=x onerror=alert(1)>hi', 'fs' => 240], $s->props, 'markup stays inert text, bad colours and unknown keys are dropped');
        $this->assertNull(BoardElement::where('eid', 'evil0002')->first(), 'unknown type');
        $this->assertNull(BoardElement::where('eid', 'x')->first(), 'bad id');

        $line = BoardElement::where('eid', 'evil0003')->first();
        $this->assertEquals(['x' => 0, 'y' => 0, 'id' => 'ok123456'], $line->props['a']);
        $this->assertEquals(['x' => 5, 'y' => 5], $line->props['b'], 'a bad binding id is dropped');
        $this->assertArrayNotHasKey('head', $line->props);
        $this->assertSame('#ffaa00', $line->props['color']);
        $this->assertCount(ElementSchema::MAX_POINTS, BoardElement::where('eid', 'evil0004')->first()->props['pts']);
        $this->assertNull(BoardElement::where('eid', 'evil0005')->first(), 'a picture that was never uploaded to this board');
    }

    public function test_a_board_holds_a_limited_number_of_things_and_a_batch_is_capped(): void
    {
        $user = $this->person();
        $board = $this->board($user);
        $ops = [];
        for ($i = 0; $i < BoardSync::MAX_OPS + 20; $i++) {
            $ops[] = $this->sticky('bulk'.str_pad((string) $i, 5, '0', STR_PAD_LEFT));
        }
        $r = $this->sync()->push($board, $user, $ops);
        $this->assertSame(BoardSync::MAX_OPS, $r['applied']);

        $this->assertSame(3000, BoardSync::MAX_ELEMENTS);
        BoardElement::insert(collect(range(1, BoardSync::MAX_ELEMENTS - BoardSync::MAX_OPS))->map(fn ($i) => [
            'board_id' => $board->id, 'eid' => 'fill'.str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'type' => 'text', 'rev' => 1, 'created_at' => now(), 'updated_at' => now(),
        ])->all());
        $r = $this->sync()->push($board, $user, [$this->sticky('onetoomany')]);
        $this->assertSame(['onetoomany'], $r['rejected']);
    }

    public function test_the_prune_command_forgets_old_tombstones_and_tells_old_browsers_to_reload(): void
    {
        $user = $this->person();
        $board = $this->board($user);
        $this->sync()->push($board, $user, [$this->sticky('aaaaaa01'), $this->sticky('aaaaaa02')]);
        $this->sync()->push($board, $user, [['id' => 'aaaaaa02', 'del' => true]]);
        BoardElement::where('eid', 'aaaaaa02')->update(['updated_at' => now()->subDays(30)]);

        $this->artisan('boards:prune')->assertSuccessful();
        $this->assertNull(BoardElement::where('eid', 'aaaaaa02')->first());
        $board->refresh();
        $this->assertSame(2, $board->floor);

        $this->assertTrue($this->sync()->changes($board, 1)['full'], 'a browser from before the line reloads');
        $this->assertFalse($this->sync()->changes($board, 2)['full']);
    }

    // ── The endpoints ─────────────────────────────────────────────────────────────────

    public function test_the_canvas_saves_and_polls_through_json(): void
    {
        $a = $this->person();
        $b = $this->person();
        $board = $this->board($a, 'department', ['members_can_edit' => true]);
        $a->departments()->attach($board->department_id);
        $b->departments()->attach($board->department_id);

        $save = $this->actingAs($a)->postJson(route('boards.save', $board), ['since' => 0, 'ops' => [$this->sticky('aaaaaa01')]])->assertOk();
        $this->assertSame(1, $save->json('rev'));
        $this->assertTrue($save->json('canEdit'));

        $poll = $this->actingAs($b)->getJson(route('boards.changes', [$board, 'since' => 0, 'x' => 12.5, 'y' => 3]))->assertOk();
        $this->assertSame('aaaaaa01', $poll->json('elements.0.id'));
        $this->assertSame([], $poll->json('people'), 'nobody else has looked yet');

        // b saves; a polls from where a was and sees b's change and b's pointer
        $this->actingAs($b)->postJson(route('boards.save', $board), ['since' => 1, 'ops' => [$this->sticky('bbbbbb02')]])->assertOk();
        $seen = $this->actingAs($a)->getJson(route('boards.changes', [$board, 'since' => 1]))->assertOk();
        $this->assertSame(['bbbbbb02'], array_column($seen->json('elements'), 'id'));
        $this->assertSame($b->name, $seen->json('people.0.name'));
        $this->assertSame(12.5, $seen->json('people.0.x'));
    }

    public function test_a_save_returns_what_other_people_changed_in_between_but_not_the_senders_own_work(): void
    {
        $a = $this->person();
        $board = $this->board($a);
        $this->sync()->push($board, $a, [$this->sticky('aaaaaa01')]);
        $this->sync()->push($board, $a, [$this->sticky('theirs001')]); // rev 2, as if somebody else saved it

        $res = $this->actingAs($a)->postJson(route('boards.save', $board), ['since' => 1, 'ops' => [$this->sticky('mine00001')]])->assertOk();
        $this->assertSame(3, $res->json('rev'));
        $this->assertSame(['theirs001'], array_column($res->json('elements'), 'id'));
    }

    public function test_people_without_access_get_nothing_and_cannot_tell_the_board_exists(): void
    {
        $owner = $this->person();
        $stranger = $this->person();
        $board = $this->board($owner);
        $this->sync()->push($board, $owner, [$this->sticky()]);

        $this->actingAs($stranger)->getJson(route('boards.changes', [$board, 'since' => 0]))->assertNotFound();
        $this->actingAs($stranger)->postJson(route('boards.save', $board), ['since' => 0, 'ops' => [$this->sticky('zzzzzz01')]])->assertNotFound();
        $this->actingAs($stranger)->get(route('boards.show', $board))->assertNotFound();
        $this->assertNull(BoardElement::where('eid', 'zzzzzz01')->first());
    }

    public function test_a_reader_can_poll_but_not_save(): void
    {
        $owner = $this->person();
        $reader = $this->person();
        $board = $this->board($owner, 'everyone');

        $this->actingAs($reader)->getJson(route('boards.changes', [$board, 'since' => 0]))->assertOk()->assertJsonPath('canEdit', false);
        $this->actingAs($reader)->postJson(route('boards.save', $board), ['since' => 0, 'ops' => [$this->sticky()]])->assertForbidden();
        $this->actingAs($reader)->post(route('boards.upload', $board), ['image' => UploadedFile::fake()->image('a.png')])->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $board = $this->board($this->person());
        $this->getJson(route('boards.changes', [$board, 'since' => 0]))->assertUnauthorized();
        $this->get(route('boards.index'))->assertRedirect();
    }

    public function test_pictures_are_checked_re_encoded_and_only_served_to_people_who_may_open_the_board(): void
    {
        $owner = $this->person();
        $stranger = $this->person();
        $board = $this->board($owner);

        $ok = $this->actingAs($owner)->post(route('boards.upload', $board), ['image' => UploadedFile::fake()->image('photo.png', 3000, 2000)], ['Accept' => 'application/json'])->assertOk();
        $file = $ok->json('file');
        $this->assertMatchesRegularExpression('/^[a-z0-9]{24}$/', $file);
        $this->assertSame(1600, $ok->json('w'));
        $this->assertSame('RIFF', substr((string) file_get_contents($board->dir().'/'.$file.'.webp'), 0, 4), 'stored as WebP');

        $this->actingAs($owner)->get($ok->json('url'))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->actingAs($stranger)->get($ok->json('url'))->assertNotFound();

        // now it can be placed on the board
        $r = $this->sync()->push($board, $owner, [['id' => 'picture01', 'type' => 'image', 'x' => 0, 'y' => 0, 'w' => 300, 'h' => 200, 'props' => ['file' => $file]]]);
        $this->assertSame(1, $r['applied']);

        File::put(sys_get_temp_dir().'/not-an-image.png', '<?php echo 1;');
        $this->actingAs($owner)->post(route('boards.upload', $board), ['image' => new UploadedFile(sys_get_temp_dir().'/not-an-image.png', 'x.png', 'image/png', null, true)], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_pictures_are_copied_with_a_duplicate_and_deleted_with_the_board(): void
    {
        $owner = $this->person();
        $board = $this->board($owner);
        $file = $this->actingAs($owner)->post(route('boards.upload', $board), ['image' => UploadedFile::fake()->image('p.png', 40, 40)], ['Accept' => 'application/json'])->json('file');
        $this->sync()->push($board, $owner, [['id' => 'picture01', 'type' => 'image', 'x' => 0, 'y' => 0, 'w' => 40, 'h' => 40, 'props' => ['file' => $file]], $this->sticky('aaaaaa01')]);

        $copy = app(Boards::class)->duplicate($owner, $board->fresh(), 'Copy');
        $this->assertSame(Board::PERSONAL, $copy->scope);
        $this->assertCount(2, $this->sync()->snapshot($copy));
        $this->assertFileExists($copy->dir().'/'.$file.'.webp');

        app(Boards::class)->delete($copy);
        $this->assertDirectoryDoesNotExist($copy->dir());
        $this->assertFileExists($board->dir().'/'.$file.'.webp');
        app(Boards::class)->delete($board);
        $this->assertDirectoryDoesNotExist($board->dir());
    }

    // ── Pages ─────────────────────────────────────────────────────────────────────────

    public function test_the_board_page_carries_the_canvas_and_what_is_on_it(): void
    {
        $owner = $this->person();
        $board = $this->board($owner, 'personal', ['title' => 'Quarter plan']);
        $this->sync()->push($board, $owner, [$this->sticky('aaaaaa01')]);

        $html = $this->actingAs($owner)->get(route('boards.show', $board))->assertOk()->getContent();
        $this->assertStringContainsString('Quarter plan', $html);
        $this->assertStringContainsString('class="board-stage"', $html);
        $this->assertStringContainsString('aaaaaa01', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_the_list_shows_the_right_boards_in_the_right_tabs(): void
    {
        $me = $this->person(['manager'], 'sales');
        $other = $this->person(['employee'], 'support');
        $mine = $this->board($me, 'personal', ['title' => 'My own']);
        $this->board($other, 'personal', ['title' => 'Their private']);
        $this->board($other, 'department', ['title' => 'Sales together']);
        $this->board($other, 'everyone', ['title' => 'Company news']);

        Livewire::actingAs($me)->test(Index::class)->assertSee('My own')->assertDontSee('Their private')->assertDontSee('Company news')
            ->call('setTab', 'departments')->assertSee('Sales together')->assertDontSee('My own')
            ->call('setTab', 'everyone')->assertSee('Company news')
            ->set('q', 'zzz')->assertSee(__('boards.no_match'));

        app(Boards::class)->archive($mine);
        Livewire::actingAs($me)->test(Index::class)->assertDontSee('My own')->call('setTab', 'archived')->assertSee('My own');
    }

    public function test_creating_a_board_from_the_list_follows_the_permissions_and_templates(): void
    {
        $employee = $this->person(['employee'], 'sales');

        $page = Livewire::actingAs($employee)->test(Index::class)->call('openCreate')
            ->set('cTitle', 'Sprint')->set('cScope', 'personal')->set('cTemplate', 'kanban')->call('create');
        $board = Board::where('title', 'Sprint')->firstOrFail();
        $page->assertRedirect(route('boards.show', $board));
        $this->assertSame($employee->id, $board->owner_id);
        $this->assertGreaterThan(3, BoardElement::where('board_id', $board->id)->count(), 'columns and a few notes');
        $this->assertSame(3, BoardElement::where('board_id', $board->id)->where('type', 'frame')->count());
        $this->assertSame('board.created', AuditLog::latest('id')->value('action'));

        // an employee cannot publish to everyone
        Livewire::actingAs($employee)->test(Index::class)->call('openCreate')
            ->set('cTitle', 'Big news')->set('cScope', 'everyone')->call('create')->assertHasErrors('cScope');
        $this->assertNull(Board::where('title', 'Big news')->first());

        // a department board in their own department works, and starts open for editing
        Livewire::actingAs($employee)->test(Index::class)->call('openCreate')
            ->set('cTitle', 'Sales wall')->set('cScope', 'department')->set('cDepartment', $this->department('sales')->id)->call('create')->assertHasNoErrors();
        $this->assertTrue(Board::where('title', 'Sales wall')->firstOrFail()->members_can_edit);

        // but not in a department they are not part of
        Livewire::actingAs($employee)->test(Index::class)->call('openCreate')
            ->set('cTitle', 'Spy wall')->set('cScope', 'department')->set('cDepartment', $this->department('support')->id)->call('create')->assertHasErrors('cScope');
        $this->assertNull(Board::where('title', 'Spy wall')->first());

        Livewire::actingAs($employee)->test(Index::class)->call('openCreate')->set('cTitle', '')->call('create')->assertHasErrors('cTitle');
    }

    public function test_every_template_builds_valid_elements(): void
    {
        $user = $this->person();
        foreach (BoardTemplates::KEYS as $key) {
            $board = app(Boards::class)->create($user, ['title' => $key, 'scope' => 'personal'], $key);
            $n = BoardElement::where('board_id', $board->id)->count();
            $this->assertSame($key === 'blank' ? 0 : $n, $n);
            if ($key !== 'blank') {
                $this->assertGreaterThan(0, $n, $key);
                $this->assertSame($n, $this->sync()->changes($board->fresh(), 0)['elements'] ? count($this->sync()->changes($board->fresh(), 0)['elements']) : 0, $key.' none rejected');
            }
        }
    }

    public function test_only_the_owner_renames_shares_archives_and_deletes_and_everything_is_audited(): void
    {
        $owner = $this->person();
        $friend = $this->person();
        $board = $this->board($owner);
        app(Boards::class)->share($board, $friend, 'edit');

        Livewire::actingAs($friend)->test(Show::class, ['board' => $board])->call('startRename')->assertForbidden();
        Livewire::actingAs($friend)->test(Show::class, ['board' => $board])->call('archive')->assertForbidden();
        Livewire::actingAs($friend)->test(Show::class, ['board' => $board])->call('delete')->assertForbidden();

        $page = Livewire::actingAs($owner)->test(Show::class, ['board' => $board])
            ->call('startRename')->set('rTitle', 'Renamed')->set('rDescription', 'About')->call('saveRename')->assertHasNoErrors();
        $this->assertSame('Renamed', $board->fresh()->title);

        $other = $this->person();
        $page->call('openShare')->set('sSearch', substr($other->name, 0, 5))->call('addMember', $other->id)->set('sSearch', '');
        $this->assertSame('edit', BoardMember::where('board_id', $board->id)->where('user_id', $other->id)->value('role'), 'added with the role chosen next to the search box');
        $page->call('setRole', $friend->id, 'view');
        $this->assertSame('view', BoardMember::where('board_id', $board->id)->where('user_id', $friend->id)->value('role'));
        $page->call('removeMember', $other->id);
        $this->assertNull(BoardMember::where('user_id', $other->id)->first());

        $page->call('archive');
        $this->assertTrue($board->fresh()->isArchived());
        $page->call('delete')->assertRedirect(route('boards.index'));
        $this->assertNull(Board::find($board->id));

        $actions = AuditLog::pluck('action')->all();
        foreach (['board.renamed', 'board.shared', 'board.unshared', 'board.archived', 'board.deleted'] as $a) {
            $this->assertContains($a, $actions);
        }
    }

    public function test_moving_a_board_to_another_audience_needs_the_right_to_start_one_there(): void
    {
        $employee = $this->person(['employee'], 'sales');
        $board = $this->board($employee);

        Livewire::actingAs($employee)->test(Show::class, ['board' => $board])->call('openShare')
            ->set('sScope', 'everyone')->call('saveAudience')->assertHasErrors('sScope');
        $this->assertSame('personal', $board->fresh()->scope);

        Livewire::actingAs($employee)->test(Show::class, ['board' => $board])->call('openShare')
            ->set('sScope', 'department')->set('sDepartment', $this->department('sales')->id)->set('sEdit', true)->call('saveAudience')->assertHasNoErrors();
        $fresh = $board->fresh();
        $this->assertSame(['department', $this->department('sales')->id, true], [$fresh->scope, $fresh->department_id, $fresh->members_can_edit]);

        // pinning is for company boards run by someone who may publish
        $manager = $this->person(['manager']);
        $company = $this->board($manager, 'everyone');
        Livewire::actingAs($manager)->test(Index::class)->call('togglePin', $company->id);
        $this->assertTrue($company->fresh()->pinned);
        Livewire::actingAs($employee)->test(Index::class)->call('togglePin', $company->id)->assertForbidden();
    }

    public function test_the_home_widget_shows_pinned_and_changed_company_boards_and_hides_when_quiet(): void
    {
        $publisher = $this->person(['manager']);
        $reader = $this->person();
        $board = $this->board($publisher, 'everyone', ['title' => 'Office move']);

        Livewire::actingAs($reader)->test(FeedWidget::class)->assertDontSee('Office move');

        $this->sync()->push($board, $publisher, [$this->sticky()]);
        Livewire::actingAs($reader)->test(FeedWidget::class)->assertSee('Office move')->assertSee(__('boards.updated'));

        $this->sync()->markRead($board->fresh(), $reader, $board->fresh()->rev);
        Livewire::actingAs($reader)->test(FeedWidget::class)->assertDontSee('Office move');
        $board->update(['pinned' => true]);
        Livewire::actingAs($reader)->test(FeedWidget::class)->assertSee('Office move');
    }

    public function test_the_rail_and_the_launcher_offer_boards_to_people_who_may_use_them(): void
    {
        $user = $this->person();
        $items = collect(app(Navigation::class)->grouped($user)['groups'])->flatten(1)->filter(fn ($i) => $i->route === 'boards.index');
        $this->assertCount(1, $items);
        $this->assertSame('workspace', $items->first()->group);
        $tile = HubApp::where('key', 'boards')->firstOrFail();
        $this->assertSame(['native', 'permission', 'boards.view'], [$tile->kind, $tile->visibility, $tile->permission]);

        $nobody = User::create(['name' => 'Nobody', 'email' => 'nobody@example.test', 'is_active' => true]);
        $this->assertEmpty(collect(app(Navigation::class)->items($nobody))->filter(fn ($i) => $i->route === 'boards.index'));
    }

    public function test_every_button_of_the_canvas_calls_something_the_page_component_provides(): void
    {
        $blade = file_get_contents(resource_path('views/livewire/boards/stage.blade.php'));
        $js = file_get_contents(resource_path('js/board/index.js'));
        preg_match_all('/@click="(?:[^"]*?;\s*)?([A-Za-z0-9]+)\(/', $blade, $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $method) {
            $this->assertMatchesRegularExpression('/\b'.$method.'\b/', $js, "the canvas buttons call $method(), which board/index.js does not define");
        }
        // and every engine method the glue forwards to exists
        $engine = file_get_contents(resource_path('js/board/engine.js'));
        preg_match_all("/call\('([A-Za-z0-9]+)'\)/", $js, $forwarded);
        foreach ($forwarded[1] as $method) {
            $this->assertMatchesRegularExpression('/^    (?:async )?'.$method.'\(/m', $engine, "engine.js has no $method()");
        }
    }

    public function test_the_boards_words_exist_in_both_languages(): void
    {
        $flat = fn (array $a, string $prefix = '') => collect($a)->flatMap(fn ($v, $k) => is_array($v) ? $this->flatKeys($v, $prefix.$k.'.') : [$prefix.$k])->all();
        $en = $this->flatKeys(require base_path('lang/en/boards.php'));
        $el = $this->flatKeys(require base_path('lang/el/boards.php'));
        $this->assertSame([], array_values(array_diff($en, $el)), 'missing in Greek');
        $this->assertSame([], array_values(array_diff($el, $en)), 'only in Greek');
        $this->assertNotEmpty($flat);
    }

    private function flatKeys(array $a, string $prefix = ''): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            is_array($v) ? array_push($out, ...$this->flatKeys($v, $prefix.$k.'.')) : $out[] = $prefix.$k;
        }

        return $out;
    }
}
