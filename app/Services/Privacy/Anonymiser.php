<?php

namespace App\Services\Privacy;

use App\Models\Board;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Audit;
use App\Services\Boards\Boards;
use App\Support\Backgrounds;
use App\Support\Privacy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Makes a person who has left anonymous (GDPR art. 17, and storage limitation). The account stays as an empty shell so that
 * the company's own records keep their shape: a room booking, an equipment loan or a board still says "Former employee 123".
 *
 *   removed: name, email, job title, sign-in link to Microsoft 365, preferences, picture upload, roles, departments, sessions,
 *            personal to-dos and reminders, notifications, notification devices, personal boards, visitors they hosted
 *   kept:    bookings, equipment history, shared boards and their comments (all now without a name), the audit trail (which
 *            holds numbers, not names)
 *
 * It cannot be undone. Only someone who is already deactivated can be anonymised, so nobody can lock themselves out this way.
 */
class Anonymiser
{
    public function __construct(private Boards $boards, private ErasureLedger $ledger) {}

    public function can(User $user): bool
    {
        return ! $user->is_active && ! $user->isAnonymised();
    }

    /**
     * @param  bool  $replay  repeating an erasure that had already happened (after a restore): the person may look active in the restored data
     *
     * @throws InvalidArgumentException
     */
    public function anonymise(User $user, ?User $by = null, bool $replay = false): User
    {
        if ($user->is_active && ! $replay) {
            throw new InvalidArgumentException(__('privacy.errors.active'));
        }
        if ($user->isAnonymised()) {
            throw new InvalidArgumentException(__('privacy.errors.already'));
        }
        if ($by && $by->id === $user->id) {
            throw new InvalidArgumentException(__('privacy.errors.self'));
        }

        DB::transaction(function () use ($user) {
            // What only exists for the person.
            DB::table('todos')->where('user_id', $user->id)->delete();
            DB::table('reminders')->where('user_id', $user->id)->delete();
            DB::table('push_subscriptions')->where('user_id', $user->id)->delete();
            DB::table('notifications')->where('notifiable_id', $user->id)->whereIn('notifiable_type', ['user', User::class])->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('board_presence')->where('user_id', $user->id)->delete();
            DB::table('board_reads')->where('user_id', $user->id)->delete();
            DB::table('board_members')->where('user_id', $user->id)->delete();
            DB::table('announcement_dismissals')->where('user_id', $user->id)->delete();
            DB::table('app_alerts')->where('user_id', $user->id)->delete();
            DB::table('presences')->where('user_id', $user->id)->delete();
            $own = DB::table('onboardings')->where('user_id', $user->id)->pluck('id');
            DB::table('onboarding_items')->whereIn('onboarding_id', $own)->delete();
            DB::table('onboardings')->whereIn('id', $own)->delete();
            DB::table('role_user')->where('user_id', $user->id)->delete();
            DB::table('department_user')->where('user_id', $user->id)->delete();
            Visitor::where('host_id', $user->id)->delete();

            $user->forceFill([
                'name' => __('privacy.former_employee', ['number' => $user->id], (string) setting('default_locale', config('app.locale'))),
                'email' => 'anonymised-'.$user->id.'@anonymised.invalid',
                'job_title' => null, 'microsoft_id' => null, 'password' => null, 'remember_token' => null,
                'locale' => null, 'theme' => null, 'preferences' => null, 'is_active' => false, 'anonymised_at' => now(),
            ])->save();
            $user->forgetGrants();
        });

        // Their personal boards (and the pictures on them), and the background picture they uploaded.
        foreach (Board::where('owner_id', $user->id)->where('scope', Board::PERSONAL)->get() as $board) {
            $this->boards->delete($board);
        }
        $path = Backgrounds::uploadPath($user->id);
        if (is_file($path)) {
            File::delete($path);
        }

        if (! $replay) {
            $this->ledger->record(ErasureLedger::USER, $user->id);
        }
        Audit::log('privacy.anonymised', $user, $replay ? ['replayed' => true] : [], $by);

        return $user->fresh();
    }

    /** The nightly job: anonymise everybody whose time has come. @return int how many */
    public function anonymiseLeavers(): int
    {
        $months = app(Privacy::class)->value('leavers');
        if ($months === 0) {
            return 0;
        }
        $count = 0;
        User::where('is_active', false)->whereNull('anonymised_at')->whereNotNull('deactivated_at')->where('deactivated_at', '<=', now()->subMonths($months))->orderBy('id')
            ->each(function (User $user) use (&$count) {
                $this->anonymise($user);
                $count++;
            });

        return $count;
    }
}
