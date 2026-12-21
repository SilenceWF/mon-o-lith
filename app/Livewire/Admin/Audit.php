<?php

namespace App\Livewire\Admin;

use App\Exports\AuditExport;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit as AuditTrail;
use App\Services\Audit\Evidence;
use App\Services\Audit\TrailQuery;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The audit trail: read-only table with filters, an integrity check of the hash chain, and export
 * for auditors. Needs `audit.view` (which an auditor holds without any right to change anything).
 */
class Audit extends Component
{
    use WithPagination;

    public const PER_PAGE = 50;

    /** Verify automatically up to this many entries; beyond that the button does it. */
    private const AUTO_VERIFY_LIMIT = 20000;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** First part of the action name ("auth", "entra"…). */
    #[Url(except: '')]
    public string $area = '';

    #[Url(except: '')]
    public string $actor = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** @var array{ok: bool, broken: int|null, at: string}|null result of the last integrity check */
    #[Locked]
    public ?array $integrity = null;

    public function mount(Settings $settings): void
    {
        $this->authorizeView();

        $this->integrity = $settings->get('audit_last_verified');
        if (AuditLog::count() <= self::AUTO_VERIFY_LIMIT) {
            $this->runVerification($settings, record: false);
        }
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'area', 'actor', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->authorizeView();
        $this->reset('search', 'area', 'actor', 'from', 'to');
        $this->resetPage();
    }

    /** The "Check now" button: walks the whole hash chain and records that it did. */
    public function verify(Settings $settings): void
    {
        $this->runVerification($settings, record: true);
    }

    /**
     * The filtered trail as a file. The SHA-256 of the file is written into the trail (the export is an event too), so the file that was
     * handed out can be matched to that entry later. `evidence` is the one an auditor can check without the Hub (see docs/AUDIT.md).
     *
     * @param  'csv'|'xlsx'|'evidence'  $format
     */
    public function export(string $format)
    {
        $this->authorizeView();
        abort_unless(in_array($format, ['csv', 'xlsx', 'evidence'], true), 404);

        $query = $this->query();
        $filters = $this->activeFilters();
        $label = fn (string $action) => $this->label($action);
        $stamp = now(setting('timezone', config('app.timezone')))->format('Y-m-d-Hi');

        if ($format === 'evidence') {
            $made = app(Evidence::class)->write($query, $filters, auth()->user(), $label);
            [$path, $rows, $sha, $name, $type] = [$made['path'], $made['entries'], $made['sha256'], 'audit-evidence-'.$stamp.'.ndjson', 'application/x-ndjson'];
        } else {
            $path = (new AuditExport($query, $label))->toFile($format);
            [$rows, $sha, $name, $type] = [min((clone $query)->count(), AuditExport::MAX_ROWS), (string) hash_file('sha256', $path), 'audit-'.$stamp.'.'.$format, $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        }
        AuditTrail::log('audit.exported', null, ['format' => $format, 'filters' => $filters ?: null, 'rows' => $rows, 'sha256' => $sha]);

        return response()->download($path, $name, ['Content-Type' => $type])->deleteFileAfterSend();
    }

    /** Last month, this month, last quarter, this year, in the company's time. */
    public function period(string $which): void
    {
        $this->authorizeView();
        $now = now(setting('timezone', config('app.timezone')));
        [$from, $to] = match ($which) {
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_quarter' => [$now->copy()->subQuarterNoOverflow()->startOfQuarter(), $now->copy()->subQuarterNoOverflow()->endOfQuarter()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()],
            default => abort(404),
        };
        $this->from = $from->format('Y-m-d');
        $this->to = $to->format('Y-m-d');
        $this->resetPage();
    }

    /** @return array<string, string> */
    public function activeFilters(): array
    {
        return array_filter(['q' => $this->search, 'area' => $this->area, 'actor' => $this->actor, 'from' => $this->from, 'to' => $this->to]);
    }

    public function previous(): void
    {
        $this->previousPage();
    }

    public function next(): void
    {
        $this->nextPage();
    }

    public function render()
    {
        $this->authorizeView();

        $logs = $this->query()->with(['actor', 'target'])->orderByDesc('id')->paginate(self::PER_PAGE);

        $labels = [];
        foreach ($logs as $log) {
            $labels[$log->action] ??= $this->label($log->action);
        }

        $areas = AuditLog::query()->distinct()->pluck('action')
            ->map(fn (string $a) => explode('.', $a)[0])->unique()->sort()->values();
        $actors = User::whereIn('id', AuditLog::query()->whereNotNull('actor_user_id')->select('actor_user_id')->distinct())
            ->orWhereIn('id', AuditLog::query()->whereNotNull('target_user_id')->select('target_user_id')->distinct())
            ->orderBy('name')->get(['id', 'name']);

        return view('livewire.admin.audit', [
            'logs' => $logs,
            'labels' => $labels,
            'areas' => $areas,
            'actors' => $actors,
            'query' => $this->activeFilters(),
            'filtered' => $this->search !== '' || $this->area !== '' || $this->actor !== '' || $this->from !== '' || $this->to !== '',
        ])->title(__('admin.nav.audit'));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────

    /** $record also writes the check itself into the trail (not done when the page opens). */
    private function runVerification(Settings $settings, bool $record): void
    {
        $this->authorizeView();

        $broken = AuditTrail::firstBrokenLink();
        $this->integrity = ['ok' => $broken === null, 'broken' => $broken, 'at' => now()->toIso8601String()];
        $settings->set('audit_last_verified', $this->integrity);

        if ($record) {
            AuditTrail::log('audit.verified', null, ['ok' => $broken === null, 'broken_at' => $broken]);
        }
    }

    /** The filtered entries (no ordering, no relations). */
    private function query(): Builder
    {
        return TrailQuery::build(['q' => $this->search, 'area' => $this->area, 'actor' => $this->actor, 'from' => $this->from, 'to' => $this->to]);
    }

    /** "Signed in" for auth.login; the raw action when there is no translation. */
    private function label(string $action): string
    {
        return TrailQuery::label($action);
    }

    private function authorizeView(): void
    {
        abort_unless(auth()->user()?->can('audit.view'), 403);
    }
}
