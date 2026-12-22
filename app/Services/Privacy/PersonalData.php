<?php

namespace App\Services\Privacy;

use App\Models\AppAlert;
use App\Models\AssetLoan;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardComment;
use App\Models\BoardMember;
use App\Models\Booking;
use App\Models\Onboarding;
use App\Models\Presence;
use App\Models\PushSubscription;
use App\Models\Reminder;
use App\Models\Todo;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Support\Facades\DB;

/**
 * Everything the Hub holds about one person, as a structure that becomes a file (GDPR art. 15 and 20). It is the person's own
 * data: what others typed about third parties (the names, phones and plates of visitors a person hosted, the other people on a
 * board) is left out, and so are secrets (passwords, push keys, session tokens).
 */
class PersonalData
{
    public function for(User $user): array
    {
        $user->loadMissing('departments', 'roles');
        $tz = (string) setting('timezone', 'Europe/Athens');
        $when = fn ($t) => $t?->copy()->setTimezone($tz)->format('Y-m-d H:i');

        return [
            'about' => [
                'what' => 'The personal data this Hub holds about you.',
                'produced' => now()->setTimezone($tz)->format('Y-m-d H:i'),
                'left_out' => 'Passwords and keys, and what other people entered about third parties (for example the names of visitors you hosted).',
                'controller' => (string) setting('company.name', ''),
                'contact' => (string) (loc(setting('company.privacy_contact')) ?: setting('company.contact_email', '')),
            ],
            'account' => [
                'name' => $user->name, 'email' => $user->email, 'job_title' => $user->job_title, 'language' => $user->locale, 'theme' => $user->theme,
                'preferences' => $user->preferences, 'last_sign_in' => $when($user->last_login_at), 'active' => $user->is_active, 'created' => $when($user->created_at),
                'departments' => $user->departments->map(fn ($d) => $d->label())->values()->all(),
                'roles' => $user->roles->map(fn ($r) => $r->label())->unique()->values()->all(),
            ],
            'room_bookings' => Booking::with('room:id,name,key')->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('created_by', $user->id))->orderBy('starts_at')->get()
                ->map(fn (Booking $b) => ['room' => $b->room?->label(), 'title' => $b->title, 'description' => $b->description, 'from' => $when($b->starts_at), 'to' => $when($b->ends_at), 'status' => $b->status, 'attendees' => $b->attendees])->all(),
            'todos' => Todo::of($user)->orderBy('id')->get()->map(fn (Todo $t) => ['title' => $t->title, 'notes' => $t->notes, 'due' => $t->due_on?->format('Y-m-d'), 'important' => $t->important, 'done' => $when($t->done_at)])->all(),
            'reminders' => Reminder::of($user)->orderBy('remind_at')->get()->map(fn (Reminder $r) => ['title' => $r->title, 'notes' => $r->notes, 'at' => $when($r->remind_at), 'repeat' => $r->repeat])->all(),
            'equipment_and_vehicles' => AssetLoan::with('asset:id,name,tag')->where('user_id', $user->id)->orderBy('taken_at')->get()
                ->map(fn (AssetLoan $l) => ['item' => $l->asset?->name.($l->asset?->tag ? ' ('.$l->asset->tag.')' : ''), 'taken' => $when($l->taken_at), 'returned' => $when($l->returned_at), 'purpose' => $l->purpose, 'note_on_return' => $l->return_note])->all(),
            'boards' => [
                'started' => Board::where('owner_id', $user->id)->orderBy('id')->get(['title', 'scope', 'created_at'])->map(fn ($b) => ['title' => $b->title, 'scope' => $b->scope, 'created' => $when($b->created_at)])->all(),
                'shared_with_you' => BoardMember::with('board:id,title')->where('user_id', $user->id)->get()->map(fn ($m) => ['title' => $m->board?->title, 'role' => $m->role])->all(),
                'comments' => BoardComment::with('board:id,title')->where('user_id', $user->id)->orderBy('id')->get()->map(fn ($c) => ['board' => $c->board?->title, 'text' => $c->body, 'at' => $when($c->created_at)])->all(),
                'dots_given' => (int) DB::table('board_votes')->where('user_id', $user->id)->sum('dots'),
            ],
            'visitors_you_hosted' => Visitor::where('host_id', $user->id)->orderBy('expected_on')->get()->map(fn (Visitor $v) => ['date' => $v->expected_on->format('Y-m-d'), 'time' => $v->expected_time, 'company' => $v->company, 'purpose' => $v->purpose])->all(),
            'notifications' => DB::table('notifications')->where('notifiable_id', $user->id)->whereIn('notifiable_type', ['user', User::class])->orderBy('created_at')->get(['data', 'created_at', 'read_at'])
                ->map(fn ($n) => ['title' => json_decode($n->data, true)['title'] ?? null, 'text' => json_decode($n->data, true)['body'] ?? null, 'at' => $n->created_at, 'read' => $n->read_at])->all(),
            'your_new_starter_checklist' => Onboarding::with('items')->where('user_id', $user->id)->orderBy('start_date')->get()->map(fn (Onboarding $o) => [
                'first_day' => $o->start_date->format('Y-m-d'), 'finished' => $when($o->completed_at),
                'steps' => $o->items->map(fn ($i) => ['step' => $i->label(), 'due' => $i->due_on->format('Y-m-d'), 'done' => $when($i->done_at)])->all(),
            ])->all(),
            'notices_from_other_apps' => AppAlert::with('app:id,name')->where('user_id', $user->id)->orderBy('id')->get()->map(fn (AppAlert $a) => ['from' => $a->app?->name, 'notice' => $a->heading(), 'due' => $a->due_on?->format('Y-m-d'), 'received' => $when($a->created_at)])->all(),
            'where_you_said_you_work' => Presence::where('user_id', $user->id)->orderBy('on')->get()->map(fn (Presence $p) => ['day' => $p->on->format('Y-m-d'), 'status' => $p->status])->all(),
            'announcements_you_closed' => DB::table('announcement_dismissals')->join('announcements', 'announcements.id', '=', 'announcement_dismissals.announcement_id')->where('announcement_dismissals.user_id', $user->id)
                ->orderBy('dismissed_at')->get(['announcements.title', 'announcement_dismissals.dismissed_at'])->map(fn ($r) => ['title' => loc(json_decode($r->title, true)), 'at' => $r->dismissed_at])->all(),
            'devices_for_notifications' => PushSubscription::where('user_id', $user->id)->get()->map(fn ($d) => ['browser' => $d->user_agent, 'added' => $when($d->created_at), 'last_used' => $when($d->last_used_at)])->all(),
            'activity_log' => AuditLog::where('actor_user_id', $user->id)->orderByDesc('id')->limit(2000)->get()->map(fn ($l) => ['when' => $l->created_at->copy()->setTimezone($tz)->format('Y-m-d H:i'), 'action' => $l->action, 'ip_address' => $l->ip_address])->all(),
        ];
    }

    public function filename(User $user): string
    {
        return 'my-data-'.$user->id.'-'.now()->format('Ymd').'.json';
    }

    public function json(User $user): string
    {
        return json_encode($this->for($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }
}
