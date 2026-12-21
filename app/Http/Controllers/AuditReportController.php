<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit as AuditTrail;
use App\Services\Audit\TrailQuery;
use App\Support\Version;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Two printable reports for audits (use the browser's Print → Save as PDF): what the trail says for a selection, and an access review (who
 * can do what). Both are recorded in the trail when they are produced.
 */
class AuditReportController extends Controller
{
    /** Entries listed in full; the selection itself can be larger (the evidence file has all of it). */
    private const LISTED = 1000;

    public function report(Request $request)
    {
        $filters = array_filter($request->only(['q', 'area', 'actor', 'from', 'to']), fn ($v) => is_string($v) && $v !== '');
        $query = TrailQuery::build($filters);
        $total = (clone $query)->count();
        $broken = AuditTrail::firstBrokenLink();
        $tail = AuditLog::query()->orderByDesc('id')->first(['id', 'hash']);
        $entries = AuditLog::count(); // before this report is itself written into the trail

        $byArea = (clone $query)->selectRaw("substr(action, 1, instr(action || '.', '.') - 1) as area, count(*) as n")->groupBy('area')->orderByDesc('n')->get()->map(fn ($r) => ['area' => $r->area, 'n' => (int) $r->n]);
        $byPerson = (clone $query)->whereNotNull('actor_user_id')->selectRaw('actor_user_id, count(*) as n')->groupBy('actor_user_id')->orderByDesc('n')->limit(10)->get();
        $people = User::whereIn('id', $byPerson->pluck('actor_user_id'))->pluck('name', 'id');
        $logs = (clone $query)->with(['actor:id,name', 'target:id,name'])->orderBy('id')->limit(self::LISTED)->get();

        AuditTrail::log('audit.report', null, ['filters' => $filters ?: null, 'rows' => $total]);

        return view('audit.report', [
            'filters' => $filters, 'total' => $total, 'listed' => $logs->count(), 'logs' => $logs, 'byArea' => $byArea,
            'byPerson' => $byPerson->map(fn ($r) => ['name' => $people[$r->actor_user_id] ?? '#'.$r->actor_user_id, 'n' => (int) $r->n]),
            'first' => (clone $query)->min('created_at'), 'last' => (clone $query)->max('created_at'),
            'integrity' => ['ok' => $broken === null, 'broken' => $broken, 'entries' => $entries, 'last_id' => $tail?->id, 'last_hash' => $tail?->hash],
            'labels' => fn (string $action) => TrailQuery::label($action), 'company' => $this->company(), 'version' => Version::current(),
            'by' => $request->user(), 'people' => $filters['actor'] ?? null ? User::find((int) $filters['actor'])?->name : null,
            'title' => __('evidence.report.title'),
        ]);
    }

    public function access(Request $request)
    {
        abort_unless($request->user()->can('users.view'), 403);
        $data = $this->accessData();
        AuditTrail::log('audit.access_review', null, ['people' => $data['people']->count()]);

        return view('audit.access', $data + ['company' => $this->company(), 'version' => Version::current(), 'by' => $request->user(), 'title' => __('evidence.access.title')]);
    }

    public function accessCsv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('users.view'), 403);
        $data = $this->accessData();
        AuditTrail::log('audit.access_review', null, ['people' => $data['people']->count(), 'format' => 'csv']);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('evidence.access.name'), __('evidence.access.email'), __('evidence.access.status'), __('evidence.access.departments'), __('evidence.access.roles'), __('evidence.access.last_sign_in'), __('evidence.access.created')], ',', '"', '');
            foreach ($data['people'] as $p) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v, [
                    $p['name'], $p['email'], $p['active'] ? __('evidence.access.active') : __('evidence.access.inactive'), $p['departments'], $p['roles'], $p['last_sign_in'], $p['created'],
                ]), ',', '"', '');
            }
            fclose($out);
        }, 'access-review-'.now(setting('timezone', config('app.timezone')))->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{people: Collection, roles: Collection, counts: array<string, int>} */
    private function accessData(): array
    {
        $departments = Department::pluck('name', 'id');
        $roles = Role::with('grants')->orderBy('sort_order')->get();
        $rows = DB::table('role_user')->get()->groupBy('user_id');
        $roleNames = $roles->mapWithKeys(fn (Role $r) => [$r->id => loc($r->name)]);

        $people = User::with('departments')->whereNull('anonymised_at')->orderByDesc('is_active')->orderBy('name')->get()->map(function (User $u) use ($rows, $roleNames, $departments) {
            $mine = collect($rows->get($u->id, []))->map(fn ($r) => ($roleNames[$r->role_id] ?? '#'.$r->role_id).($r->department_id ? ' ('.loc($departments[$r->department_id] ?? '').')' : ''))->all();

            return [
                'name' => $u->name, 'email' => $u->email, 'active' => (bool) $u->is_active, 'departments' => $u->departments->map(fn ($d) => loc($d->name).($d->pivot->is_lead ? '*' : ''))->implode(', '),
                'roles' => implode(', ', $mine), 'role_count' => count($mine), 'last_sign_in' => $u->last_login_at ? local_dt($u->last_login_at, 'Y-m-d') : '', 'created' => local_dt($u->created_at, 'Y-m-d'),
                'stale' => $u->is_active && (! $u->last_login_at || $u->last_login_at->lt(now()->subDays(90))),
            ];
        });
        $adminRole = $roles->firstWhere('key', Role::ADMIN);

        return [
            'people' => $people, 'roles' => $roles,
            'counts' => [
                'active' => $people->where('active', true)->count(), 'inactive' => $people->where('active', false)->count(), 'stale' => $people->where('stale', true)->count(),
                'inactive_with_roles' => $people->where('active', false)->where('role_count', '>', 0)->count(),
                'admins' => $adminRole ? DB::table('role_user')->join('users', 'users.id', '=', 'role_user.user_id')->where('role_user.role_id', $adminRole->id)->where('users.is_active', true)->distinct()->count('users.id') : 0,
            ],
        ];
    }

    private function company(): string
    {
        return (string) setting('company.legal_name', setting('company.name', config('app.product')));
    }
}
