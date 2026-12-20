<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\BoardComment;
use App\Models\BoardElement;
use App\Models\User;
use App\Services\Boards\BoardSocial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Working together on a board: comments pinned to the canvas, dot voting, and the laser pointer. */
class BoardSocialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function person(string $name = 'Pat'): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name]);
    }

    /** A company-wide board everybody can see but only its owner (and board managers) can change. */
    private function announcement(User $owner): Board
    {
        $board = Board::create(['title' => 'Plan', 'scope' => Board::EVERYONE, 'owner_id' => $owner->id, 'members_can_edit' => false, 'rev' => 1]);
        foreach (['n1' => 'sticky', 'n2' => 'sticky', 'ln' => 'line', 'fr' => 'frame'] as $eid => $type) {
            BoardElement::create(['board_id' => $board->id, 'eid' => $eid, 'type' => $type, 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'z' => 1, 'props' => [], 'rev' => 1]);
        }

        return $board;
    }

    private function url(Board $board, string $path): string
    {
        return "/boards/{$board->id}/$path";
    }

    // ── Comments ──────────────────────────────────────────────────────────────────────

    public function test_anyone_who_can_see_a_board_can_comment_and_everyone_sees_it(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $reader = $this->person('Reader Rita');

        $this->actingAs($reader)->postJson($this->url($board, 'comments'), ['body' => 'Is this the final date?', 'x' => 120.5, 'y' => 80])->assertOk()
            ->assertJsonPath('comments.0.body', 'Is this the final date?')->assertJsonPath('comments.0.by.name', 'Reader Rita')->assertJsonPath('comments.0.mine', true);

        $this->actingAs($owner)->getJson($this->url($board, 'social'))->assertOk()
            ->assertJsonPath('comments.0.x', 120.5)->assertJsonPath('comments.0.mine', false)->assertJsonPath('comments.0.canResolve', true);
    }

    public function test_people_who_cannot_see_the_board_cannot_comment_vote_or_point(): void
    {
        $owner = $this->person();
        $secret = Board::create(['title' => 'Secret', 'scope' => Board::PERSONAL, 'owner_id' => $owner->id, 'members_can_edit' => false, 'rev' => 1]);
        $stranger = $this->person('Stranger');

        $this->actingAs($stranger);
        $this->getJson($this->url($secret, 'social'))->assertNotFound();
        $this->postJson($this->url($secret, 'comments'), ['body' => 'hi'])->assertNotFound();
        $this->postJson($this->url($secret, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertNotFound();
        $this->postJson($this->url($secret, 'laser'), ['x' => 1, 'y' => 1])->assertNotFound();
        $this->postJson($this->url($secret, 'laser'), [])->assertNotFound();
        $this->assertSame(0, BoardComment::count());
    }

    public function test_replies_join_the_thread_and_reopen_it(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $rita = $this->person('Reader Rita');
        $root = app(BoardSocial::class)->comment($board, $rita, ['body' => 'Question', 'x' => 5, 'y' => 6]);
        app(BoardSocial::class)->resolve($board, $rita, $root, true);
        $this->assertNotNull($root->fresh()->resolved_at);

        $this->actingAs($owner)->postJson($this->url($board, 'comments'), ['body' => 'Answer', 'parent' => $root->id, 'x' => 999, 'y' => 999])->assertOk()
            ->assertJsonPath('comments.0.replies.0.body', 'Answer')->assertJsonPath('comments.0.resolved', false);
        $reply = BoardComment::where('parent_id', $root->id)->first();
        $this->assertSame([5.0, 6.0], [$reply->x, $reply->y], 'a reply stays where its thread is');
    }

    public function test_only_the_author_or_an_editor_may_delete_resolve_or_change_a_comment(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $rita = $this->person('Reader Rita');
        $other = $this->person('Other Omar');
        $comment = app(BoardSocial::class)->comment($board, $rita, ['body' => 'Mine', 'x' => 1, 'y' => 1]);

        $this->actingAs($other);
        $this->patchJson($this->url($board, "comments/{$comment->id}"), ['resolved' => true])->assertForbidden();
        $this->patchJson($this->url($board, "comments/{$comment->id}"), ['body' => 'Hacked'])->assertForbidden();
        $this->deleteJson($this->url($board, "comments/{$comment->id}"))->assertForbidden();
        $this->assertSame('Mine', $comment->fresh()->body);

        $this->actingAs($rita)->patchJson($this->url($board, "comments/{$comment->id}"), ['body' => 'Mine, edited'])->assertOk();
        $this->assertSame('Mine, edited', $comment->fresh()->body);
        $this->actingAs($owner)->patchJson($this->url($board, "comments/{$comment->id}"), ['resolved' => true])->assertOk();
        $this->assertNotNull($comment->fresh()->resolved_at);
        $this->actingAs($owner)->deleteJson($this->url($board, "comments/{$comment->id}"))->assertOk();
        $this->assertNull(BoardComment::find($comment->id));
    }

    public function test_deleting_a_thread_takes_its_replies_and_a_comment_of_another_board_cannot_be_touched(): void
    {
        $owner = $this->person();
        $one = $this->announcement($owner);
        $two = $this->announcement($owner);
        $root = app(BoardSocial::class)->comment($one, $owner, ['body' => 'Root', 'x' => 0, 'y' => 0]);
        app(BoardSocial::class)->comment($one, $owner, ['body' => 'Reply', 'parent' => $root->id]);

        $this->actingAs($owner)->deleteJson($this->url($two, "comments/{$root->id}"))->assertForbidden(); // through the wrong board
        $this->assertSame(2, BoardComment::count());
        $this->actingAs($owner)->deleteJson($this->url($one, "comments/{$root->id}"))->assertOk();
        $this->assertSame(0, BoardComment::count());
    }

    public function test_comments_are_checked_and_limited(): void
    {
        $owner = $this->person();
        $board = $this->announcement($owner);
        $this->actingAs($owner);

        $this->postJson($this->url($board, 'comments'), ['body' => ''])->assertStatus(422);
        $this->postJson($this->url($board, 'comments'), ['body' => '   '])->assertStatus(422);
        $this->postJson($this->url($board, 'comments'), ['body' => str_repeat('x', 1001)])->assertStatus(422);
        $this->postJson($this->url($board, 'comments'), ['body' => 'orphan', 'parent' => 99999])->assertStatus(422);
        $this->postJson($this->url($board, 'comments'), ['body' => 'far', 'x' => 'abc'])->assertStatus(422);

        $this->postJson($this->url($board, 'comments'), ['body' => 'Far away', 'x' => 1e12, 'y' => -1e12])->assertOk();
        $this->assertSame([1000000.0, -1000000.0], [BoardComment::first()->x, BoardComment::first()->y], 'clamped to the canvas');

        DB::table('board_comments')->insert(array_map(fn ($i) => ['board_id' => $board->id, 'user_id' => $owner->id, 'x' => 0, 'y' => 0, 'body' => "c$i", 'created_at' => now(), 'updated_at' => now()], range(1, BoardSocial::MAX_COMMENTS - 1)));
        $this->postJson($this->url($board, 'comments'), ['body' => 'one too many'])->assertStatus(422);
    }

    public function test_html_in_a_comment_is_only_ever_text(): void
    {
        $owner = $this->person();
        $board = $this->announcement($owner);
        $this->actingAs($owner)->postJson($this->url($board, 'comments'), ['body' => '<img src=x onerror=alert(1)>', 'x' => 1, 'y' => 1])->assertOk()
            ->assertJsonPath('comments.0.body', '<img src=x onerror=alert(1)>'); // JSON: the browser inserts it as text (see social.js), never as HTML
    }

    public function test_a_frozen_board_takes_no_new_comments_or_votes_but_can_still_be_read(): void
    {
        $owner = $this->person();
        $board = $this->announcement($owner);
        $root = app(BoardSocial::class)->comment($board, $owner, ['body' => 'Before', 'x' => 1, 'y' => 1]);
        $board->update(['archived_at' => now(), 'votes_open' => true]);

        $this->actingAs($owner);
        $this->getJson($this->url($board, 'social'))->assertOk()->assertJsonPath('comments.0.canDelete', false);
        $this->postJson($this->url($board, 'comments'), ['body' => 'After'])->assertForbidden();
        $this->deleteJson($this->url($board, "comments/{$root->id}"))->assertForbidden();
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertForbidden();
        $this->postJson($this->url($board, 'votes/session'), ['action' => 'close'])->assertForbidden();
    }

    public function test_the_owner_and_the_thread_starter_are_told_but_not_too_often_and_not_about_themselves(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $rita = $this->person('Reader Rita');
        $svc = app(BoardSocial::class);

        $root = $svc->comment($board, $rita, ['body' => 'First', 'x' => 1, 'y' => 1]);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('Reader Rita commented on “Plan”', $owner->notifications()->first()->data['title']);
        $this->assertSame(0, $rita->notifications()->count(), 'nobody is told about their own comment');

        $svc->comment($board, $rita, ['body' => 'Another', 'x' => 2, 'y' => 2]);
        $this->assertSame(1, $owner->notifications()->count(), 'one notice per board every ten minutes');

        $svc->comment($board, $owner, ['body' => 'Reply', 'parent' => $root->id]);
        $this->assertSame(1, $rita->notifications()->count(), 'the thread starter hears the answer');
    }

    // ── Votes ─────────────────────────────────────────────────────────────────────────

    public function test_only_editors_run_a_vote_and_a_new_vote_starts_from_nothing(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $rita = $this->person('Reader Rita');

        $this->actingAs($rita)->postJson($this->url($board, 'votes/session'), ['action' => 'open'])->assertForbidden();
        $this->actingAs($owner)->postJson($this->url($board, 'votes/session'), ['action' => 'open', 'per' => 3])->assertOk()
            ->assertJsonPath('votes.open', true)->assertJsonPath('votes.per', 3)->assertJsonPath('votes.left', 3);

        $this->actingAs($rita)->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertOk();
        $this->actingAs($owner)->postJson($this->url($board, 'votes/session'), ['action' => 'close'])->assertOk()->assertJsonPath('votes.totals.n1', 1);
        $this->actingAs($owner)->postJson($this->url($board, 'votes/session'), ['action' => 'open'])->assertOk()->assertJsonPath('votes.totals', []);
        $this->postJson($this->url($board, 'votes/session'), ['action' => 'explode'])->assertStatus(422);
    }

    public function test_dots_stay_within_the_budget_and_can_be_taken_back(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        app(BoardSocial::class)->session($board, $owner, 'open', 3);
        $rita = $this->person('Reader Rita');
        $this->actingAs($rita);

        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertOk();
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertOk();
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n2', 'delta' => 1])->assertOk()->assertJsonPath('votes.left', 0)->assertJsonPath('votes.mine.n1', 2)->assertJsonPath('votes.totals.n1', 2);
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n2', 'delta' => 1])->assertStatus(422);

        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => -1])->assertOk()->assertJsonPath('votes.left', 1)->assertJsonPath('votes.mine.n1', 1);
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => -1])->assertOk()->assertJsonMissingPath('votes.mine.n1');
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => -1])->assertOk(); // nothing to take back: no harm
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 5])->assertStatus(422);
    }

    public function test_totals_add_up_across_people_and_only_notes_can_be_voted_on(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        app(BoardSocial::class)->session($board, $owner, 'open', 5);
        $rita = $this->person('Reader Rita');
        $omar = $this->person('Other Omar');

        $this->actingAs($rita)->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertOk();
        $this->actingAs($omar)->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertOk()->assertJsonPath('votes.totals.n1', 2)->assertJsonPath('votes.mine.n1', 1);
        $this->actingAs($rita)->getJson($this->url($board, 'social'))->assertJsonPath('votes.mine.n1', 1)->assertJsonPath('votes.totals.n1', 2);

        foreach (['ln', 'fr', 'ghost'] as $eid) {
            $this->postJson($this->url($board, 'votes'), ['eid' => $eid, 'delta' => 1])->assertStatus(422);
        }
        BoardElement::where('eid', 'n2')->update(['deleted' => true]);
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n2', 'delta' => 1])->assertStatus(422);
    }

    public function test_voting_needs_an_open_vote_and_clearing_empties_it(): void
    {
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $this->actingAs($owner)->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertStatus(422);

        app(BoardSocial::class)->session($board, $owner, 'open', 5);
        $this->postJson($this->url($board, 'votes'), ['eid' => 'n1', 'delta' => 1])->assertOk();
        $this->postJson($this->url($board, 'votes/session'), ['action' => 'clear'])->assertOk()->assertJsonPath('votes.open', true)->assertJsonPath('votes.totals', []);
    }

    // ── Poll fingerprint and the laser ───────────────────────────────────────────────

    public function test_the_poll_carries_a_fingerprint_that_changes_with_comments_and_votes(): void
    {
        $owner = $this->person();
        $board = $this->announcement($owner);
        $this->actingAs($owner);
        $first = $this->getJson($this->url($board, 'changes').'?since=1')->assertOk()->json('social');
        $this->assertSame($first, $this->getJson($this->url($board, 'changes').'?since=1')->json('social'), 'nothing happened: the same');

        app(BoardSocial::class)->comment($board, $owner, ['body' => 'New', 'x' => 1, 'y' => 1]);
        $second = $this->getJson($this->url($board, 'changes').'?since=1')->json('social');
        $this->assertNotSame($first, $second);

        app(BoardSocial::class)->session($board, $owner, 'open', 4);
        $third = $this->getJson($this->url($board, 'changes').'?since=1')->json('social');
        $this->assertNotSame($second, $third);
        app(BoardSocial::class)->vote($board->fresh(), $owner, 'n1', 1);
        $this->assertNotSame($third, $this->getJson($this->url($board, 'changes').'?since=1')->json('social'));
    }

    public function test_the_laser_is_seen_by_others_for_a_moment_and_never_stored(): void
    {
        Cache::flush();
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $rita = $this->person('Reader Rita');

        $this->actingAs($owner)->postJson($this->url($board, 'laser'), ['x' => 10.04, 'y' => -20])->assertOk()->assertJsonPath('lasers', []);
        $seen = $this->actingAs($rita)->postJson($this->url($board, 'laser'), [])->assertOk()->json('lasers');
        $this->assertEquals([['id' => $owner->id, 'name' => 'Owner Olga', 'initials' => 'OO', 'color' => $owner->id % 8, 'x' => 10.0, 'y' => -20.0]], $seen);
        $this->assertSame($seen, $this->getJson($this->url($board, 'changes').'?since=1')->json('lasers'), 'and it rides on the normal poll');

        $this->actingAs($owner)->postJson($this->url($board, 'laser'), [])->assertOk(); // asking does not move it
        $this->assertCount(1, $this->actingAs($rita)->postJson($this->url($board, 'laser'), [])->json('lasers'));

        $this->actingAs($owner)->postJson($this->url($board, 'laser'), ['x' => null, 'y' => null])->assertOk(); // stopped
        $this->assertSame([], $this->actingAs($rita)->postJson($this->url($board, 'laser'), [])->json('lasers'));
        $this->assertSame(0, DB::table('board_comments')->count() + DB::table('board_votes')->count(), 'nothing in the database');
    }

    public function test_a_laser_that_was_not_refreshed_disappears(): void
    {
        Cache::flush();
        $owner = $this->person('Owner Olga');
        $board = $this->announcement($owner);
        $rita = $this->person('Reader Rita');
        $this->actingAs($owner)->postJson($this->url($board, 'laser'), ['x' => 1, 'y' => 1])->assertOk();

        $this->travel(BoardSocial::LASER_SECONDS + 1)->seconds();

        $this->assertSame([], $this->actingAs($rita)->postJson($this->url($board, 'laser'), [])->json('lasers'));
    }
}
