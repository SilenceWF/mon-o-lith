<?php

namespace App\Services;

use App\Models\Department;
use App\Models\EntraCandidate;
use App\Models\EntraMapping;
use App\Support\GraphToken;
use App\Support\Settings;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns what Microsoft 365 knows about a person into defaults for the approval queue.
 *
 * Rules live in `entra_mappings`: a Microsoft 365 department (or, when switched on, a security group) leads to a
 * Hub role and/or a Hub department. On top of the rules, a Microsoft 365 department that simply looks like one
 * of the Hub's departments suggests that department. These are only suggestions: an administrator approves.
 *
 * Reading someone's groups needs the extra Graph permission GroupMember.Read.All, so it happens only when the
 * administrator switched it on, and a failure never blocks anything.
 */
class EntraMapper
{
    /** @var array<string, string[]> group names/ids per Microsoft ID, for the current request */
    private array $groupCache = [];

    public function __construct(private Settings $settings) {}

    public function groupsEnabled(): bool
    {
        return (bool) $this->settings->get('entra_sync.groups_enabled', false);
    }

    /**
     * @param  Collection<int, Department>|null  $departments  all departments (pass them in to avoid one query per person)
     * @param  Collection<int, EntraMapping>|null  $mappings  all rules
     * @return array{roles: int[], departments: int[], rules: string[]} ids of suggested roles and departments, and why
     */
    public function suggest(EntraCandidate $candidate, ?Collection $departments = null, ?Collection $mappings = null): array
    {
        $departments ??= Department::orderBy('sort_order')->get();
        $mappings ??= EntraMapping::query()->get();

        $roles = [];
        $suggested = [];
        $why = [];

        $hint = $this->plain((string) $candidate->department_hint);
        $groups = $this->groupsEnabled() && $mappings->contains('source', 'group') ? $this->groupsOf($candidate) : [];

        foreach ($mappings as $rule) {
            $match = $this->plain($rule->match);
            if ($match === '') {
                continue;
            }
            $hit = $rule->source === 'group'
                ? $this->groupMatches($match, $groups)
                : $this->textMatches($hint, $match);
            if (! $hit) {
                continue;
            }
            if ($rule->role_id) {
                $roles[$rule->role_id] = $rule->role_id;
            }
            if ($rule->department_id) {
                $suggested[$rule->department_id] = $rule->department_id;
            }
            $why[] = $rule->match;
        }

        // No rule gave a department: a Microsoft 365 department that looks like one of ours is a good guess.
        if ($suggested === [] && $hint !== '') {
            foreach ($departments as $d) {
                $names = array_map(fn ($n) => $this->plain((string) $n), array_merge([$d->key], array_values((array) $d->name)));
                foreach ($names as $n) {
                    if ($n !== '' && $this->textMatches($hint, $n)) {
                        $suggested[$d->id] = $d->id;
                        break 2;
                    }
                }
            }
        }

        return ['roles' => array_values($roles), 'departments' => array_values($suggested), 'rules' => $why];
    }

    /**
     * Names and ids of the security groups the person belongs to. Needs the Graph permission
     * GroupMember.Read.All. Any problem gives an empty list: this must never stop an approval.
     *
     * @return string[]
     */
    public function groupsOf(EntraCandidate $candidate): array
    {
        if (isset($this->groupCache[$candidate->microsoft_id])) {
            return $this->groupCache[$candidate->microsoft_id];
        }
        if (GraphToken::missing() !== []) {
            return $this->groupCache[$candidate->microsoft_id] = [];
        }

        try {
            $token = GraphToken::get(
                (string) config('services.microsoft.tenant'),
                (string) config('services.microsoft.client_id'),
                (string) config('services.microsoft.client_secret'),
                fn (Response $r) => GraphToken::detail($r),
            );
            $url = 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($candidate->microsoft_id).'/memberOf?$select=id,displayName&$top=999';
            $names = [];
            $pages = 0;
            while ($url && $pages++ < 10) {
                $response = Http::withToken($token)->acceptJson()->timeout(20)->get($url);
                if (! $response->successful()) {
                    return $this->groupCache[$candidate->microsoft_id] = [];
                }
                foreach ((array) $response->json('value', []) as $group) {
                    foreach (array_filter([$group['displayName'] ?? null, $group['id'] ?? null]) as $value) {
                        $names[] = $this->plain((string) $value);
                    }
                }
                $url = ($response->json() ?? [])['@odata.nextLink'] ?? null;
            }
        } catch (Throwable $e) {
            report($e);
            $names = [];
        }

        return $this->groupCache[$candidate->microsoft_id] = array_values(array_unique($names));
    }

    /**
     * Accent- and case-insensitive text: "Ποιότητα", "ΠΟΙΟΤΗΤΑ" and "ποιοτητα" are equal. Lower-casing comes first because the
     * transliteration treats capital and small Greek letters differently ("ΠΟΙΟΤΗΤΑ" would become "piothta").
     */
    public function plain(string $text): string
    {
        return Str::ascii(mb_strtolower(trim($text)));
    }

    /** Either text contains the other ("Quality Assurance" matches the rule "quality"). */
    private function textMatches(string $hint, string $match): bool
    {
        return $hint !== '' && (str_contains($hint, $match) || str_contains($match, $hint));
    }

    /** A group rule matches a group name or id exactly (after normalising), so "IT" does not match "Security". */
    private function groupMatches(string $match, array $groups): bool
    {
        return in_array($match, $groups, true);
    }
}
