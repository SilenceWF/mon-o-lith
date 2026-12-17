<?php

namespace App\Services;

use App\Models\EntraCandidate;
use App\Models\User;
use App\Support\GraphToken;
use App\Support\Settings;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps the roster in step with Microsoft 365 (Entra ID), reading the directory with the app's own
 * credentials (Graph application permission User.Read.All).
 *
 * - Enabled, licensed member accounts that are not on the platform go to a waiting list
 *   (EntraCandidate) for an admin to add with a role and departments. Nobody is added automatically.
 * - People whose account was deleted, disabled or unlicensed are deactivated. Their history stays.
 *   Only people known to be that account are touched: linked by Microsoft ID, or whose email is the
 *   (now inactive) account's address. Admins are never touched.
 * - People the sync deactivated are re-activated if their account becomes active again.
 * - A safety brake skips deactivations when a run would remove an unusual number of people
 *   (wrong tenant, lost permission, a directory glitch). The admin can then confirm.
 */
class EntraSync
{
    public const BRAKE_MIN = 10;

    public const BRAKE_SHARE = 0.15;

    private const SELECT = 'id,displayName,mail,userPrincipalName,accountEnabled,assignedLicenses,userType,jobTitle,department';

    public function __construct(private Settings $settings) {}

    public function configured(): bool
    {
        return GraphToken::missing() === [];
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('entra_sync.enabled', false);
    }

    /** @return string[] exclusion patterns, one per line, `*` as wildcard */
    public function exclusions(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->settings->get('entra_sync.exclusions', '')))));
    }

    public function lastRun(): ?array
    {
        return $this->settings->get('entra_sync_last_run');
    }

    /**
     * Run the sync. With $dryRun nothing is written; the report says what would happen.
     * With $force the safety brake is overridden.
     *
     * @throws RuntimeException with a message an admin can act on
     */
    public function run(bool $dryRun = false, bool $force = false, User|int|null $actor = null): array
    {
        if ($missing = GraphToken::missing()) {
            throw new RuntimeException(__('admin.entra.missing', ['keys' => implode(', ', $missing)]));
        }

        try {
            $accounts = $this->fetchAccounts();
        } catch (RuntimeException $e) {
            if (! $dryRun) {
                $this->settings->set('entra_sync_last_run', ['ran_at' => now()->toIso8601String(), 'error' => $e->getMessage()]);
                Audit::log('entra.sync_failed', null, ['error' => mb_substr($e->getMessage(), 0, 300)], $actor);
            }

            throw $e;
        }
        $patterns = $this->exclusions();

        $byId = [];
        $byAddress = [];
        $eligible = [];
        $skipped = 0;
        foreach ($accounts as $a) {
            $a['excluded'] = $this->excluded($a, $patterns);
            $a['eligible'] = ! $a['excluded'] && $a['member'] && $a['enabled'] && $a['licensed'];
            $byId[$a['id']] = $a;
            foreach (array_filter([$a['mail'], $a['upn']]) as $address) {
                $byAddress[$address] = $a;
            }
            $a['eligible'] ? $eligible[$a['id']] = $a : $skipped++;
        }

        $report = [
            'ran_at' => now()->toIso8601String(),
            'dry_run' => $dryRun,
            'accounts' => count($accounts),
            'eligible' => count($eligible),
            'skipped' => $skipped,
            'linked' => [],
            'email_updated' => [],
            'deactivate' => [],
            'reactivate' => [],
            'not_found' => [],
            'new_candidates' => [],
            'brake' => false,
            'applied_deactivations' => false,
        ];

        $matchedIds = [];
        $linkedTotal = 0;
        $changes = [];

        foreach (User::query()->get() as $user) {
            $email = $user->email ? Str::lower($user->email) : null;
            if (! $user->microsoft_id && ! $email) {
                continue; // not a Microsoft 365 person
            }

            $account = $user->microsoft_id ? ($byId[$user->microsoft_id] ?? null) : null;
            // An address links a person who is not linked yet. Someone linked to an account that no longer exists is
            // not handed to whoever holds their old address now (a recycled address, a namesake): that is for an admin.
            if (! $account && ! $user->microsoft_id && $email) {
                $account = $byAddress[$email] ?? null;
            }

            if ($account) {
                $matchedIds[$account['id']] = true;
            }
            if ($account && ($account['excluded'] ?? false)) {
                continue; // the admin asked the sync to leave this account alone
            }

            $known = $user->microsoft_id || $account;
            if ($known) {
                $linkedTotal++;
            }

            if ($account && $account['eligible']) {
                if ($user->microsoft_id !== $account['id']) {
                    $changes[] = ['link', $user, $account];
                    $report['linked'][] = $user->name;
                }
                $address = $account['mail'] ?: $account['upn'];
                if ($user->microsoft_id === $account['id'] && $address && $email !== $address && ! isset($byAddress[$email])
                    && ! User::where('email', $address)->whereKeyNot($user->id)->exists()) {
                    $changes[] = ['email', $user, $address];
                    $report['email_updated'][] = $user->name.': '.$email.' → '.$address;
                }
                if (! $user->is_active && $user->deactivated_by_sync_at) {
                    $changes[] = ['reactivate', $user, $account];
                    $report['reactivate'][] = $user->name;
                }

                continue;
            }

            if (! $user->is_active) {
                continue;
            }
            if (! $known) {
                $report['not_found'][] = $user->name.' <'.$email.'>';

                continue;
            }
            if ($user->isAdmin()) {
                continue;
            }

            $reason = match (true) {
                ! $account => 'deleted',
                ! $account['enabled'] => 'disabled',
                ! $account['licensed'] => 'unlicensed',
                default => 'not_member',
            };
            $changes[] = ['deactivate', $user, $reason];
            $report['deactivate'][] = $user->name.' ('.__('admin.entra.reasons.'.$reason).')';
        }

        $deactivations = count($report['deactivate']);
        $limit = max(self::BRAKE_MIN, (int) ceil($linkedTotal * self::BRAKE_SHARE));
        $report['brake'] = $deactivations > 0 && ($eligible === [] || $deactivations > $limit);
        $report['applied_deactivations'] = $deactivations > 0 && (! $report['brake'] || $force);

        foreach ($eligible as $id => $a) {
            if (! isset($matchedIds[$id]) && ! EntraCandidate::where('microsoft_id', $id)->exists()) {
                $report['new_candidates'][] = $a['name'].' <'.($a['mail'] ?: $a['upn']).'>';
            }
        }

        if ($dryRun) {
            return $report;
        }

        DB::transaction(function () use ($changes, $eligible, $matchedIds, $report, $actor) {
            foreach ($changes as [$type, $user, $value]) {
                match ($type) {
                    'link' => $user->forceFill(['microsoft_id' => $value['id']])->save(),
                    'email' => $this->updateEmail($user, $value, $actor),
                    'reactivate' => $this->reactivate($user, $actor),
                    'deactivate' => $report['applied_deactivations'] ? $this->deactivate($user, $value, $actor) : null,
                };
            }
            $this->syncCandidates($eligible, $matchedIds);
        });

        $report['pending'] = EntraCandidate::pending()->count();
        $stored = collect($report)->except('dry_run')->all();
        $this->settings->set('entra_sync_last_run', $stored);

        Audit::log('entra.sync', null, [
            'accounts' => $report['accounts'], 'eligible' => $report['eligible'], 'linked' => count($report['linked']),
            'new_candidates' => count($report['new_candidates']), 'deactivated' => $report['applied_deactivations'] ? $deactivations : 0,
            'reactivated' => count($report['reactivate']), 'brake' => $report['brake'], 'forced' => $force && $report['brake'],
        ], $actor);

        return $report;
    }

    /** Every account in the directory, normalised. */
    private function fetchAccounts(): array
    {
        $token = GraphToken::get(
            (string) config('services.microsoft.tenant'),
            (string) config('services.microsoft.client_id'),
            (string) config('services.microsoft.client_secret'),
            fn (Response $r) => $this->explain($r),
        );

        $url = 'https://graph.microsoft.com/v1.0/users?$select='.self::SELECT.'&$top=999';
        $accounts = [];
        $pages = 0;
        while ($url && $pages++ < 200) {
            $response = Http::withToken($token)->acceptJson()->timeout(60)->get($url);
            if (! $response->successful()) {
                throw new RuntimeException($this->explain($response));
            }
            foreach ((array) $response->json('value', []) as $u) {
                $accounts[] = [
                    'id' => (string) $u['id'],
                    'name' => trim((string) ($u['displayName'] ?? '')) ?: (string) ($u['userPrincipalName'] ?? $u['id']),
                    'mail' => filled($u['mail'] ?? null) ? Str::lower($u['mail']) : null,
                    'upn' => filled($u['userPrincipalName'] ?? null) ? Str::lower($u['userPrincipalName']) : null,
                    'enabled' => (bool) ($u['accountEnabled'] ?? false),
                    'licensed' => ! empty($u['assignedLicenses']),
                    'member' => ($u['userType'] ?? 'Member') === 'Member',
                    'job_title' => $u['jobTitle'] ?? null,
                    'department' => $u['department'] ?? null,
                ];
            }
            // Not json('@odata.nextLink'): the dot in the key would be read as a path.
            $url = ($response->json() ?? [])['@odata.nextLink'] ?? null;
        }

        return $accounts;
    }

    private function excluded(array $account, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            foreach (array_filter([$account['mail'], $account['upn'], $account['name']]) as $value) {
                if (Str::is(Str::lower($pattern), Str::lower($value))) {
                    return true;
                }
            }
        }

        return false;
    }

    private function syncCandidates(array $eligible, array $matchedIds): void
    {
        foreach ($eligible as $id => $a) {
            if (isset($matchedIds[$id])) {
                EntraCandidate::where('microsoft_id', $id)->delete(); // already on the platform

                continue;
            }
            $candidate = EntraCandidate::firstOrNew(['microsoft_id' => $id]);
            $candidate->fill([
                'name' => $a['name'], 'email' => $a['mail'], 'upn' => $a['upn'],
                'job_title' => $a['job_title'], 'department_hint' => $a['department'], 'last_seen_at' => now(),
            ]);
            if (! $candidate->exists) {
                $candidate->fill(['status' => 'pending', 'first_seen_at' => now()]);
            }
            $candidate->save();
        }

        // People who left (or were excluded) before anyone approved them.
        EntraCandidate::pending()->whereNotIn('microsoft_id', array_keys($eligible))->delete();
    }

    private function deactivate(User $user, string $reason, User|int|null $actor): void
    {
        $user->forceFill(['is_active' => false, 'deactivated_by_sync_at' => now()])->save();
        Audit::log('entra.user_deactivated', $user, ['reason' => $reason, 'email' => $user->email], $actor);
    }

    private function reactivate(User $user, User|int|null $actor): void
    {
        $user->forceFill(['is_active' => true, 'deactivated_by_sync_at' => null])->save();
        Audit::log('entra.user_reactivated', $user, ['email' => $user->email], $actor);
    }

    private function updateEmail(User $user, string $address, User|int|null $actor): void
    {
        $before = $user->email;
        $user->forceFill(['email' => $address])->save();
        Audit::log('entra.email_updated', $user, ['before' => $before, 'after' => $address], $actor);
    }

    private function explain(Response $response): string
    {
        $key = GraphToken::errorKey($response);
        $params = ['status' => $response->status(), 'detail' => GraphToken::detail($response), 'from' => '—'];

        return match ($key) {
            'bad_secret', 'expired_secret', 'bad_tenant' => __('admin.mail.errors.'.$key, $params),
            'access_denied' => __('admin.entra.errors.permission'),
            default => __('admin.entra.errors.generic', $params),
        };
    }
}
