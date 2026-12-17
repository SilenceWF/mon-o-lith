<?php

namespace App\Livewire\Admin;

use App\Exports\AuditExport;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit as AuditTrail;
use App\Support\Settings;
use Carbon\Carbon;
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

    /** @param  'csv'|'xlsx'  $format */
    public function export(string $format)
    {
        $this->authorizeView();
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);

        $query = $this->query();
        $filters = array_filter(['q' => $this->search, 'area' => $this->area, 'actor' => $this->actor, 'from' => $this->from, 'to' => $this->to]);
        AuditTrail::log('audit.exported', null, ['format' => $format, 'filters' => $filters ?: null, 'rows' => min((clone $query)->count(), AuditExport::MAX_ROWS)]);

        $export = new AuditExport($query, fn (string $action) => $this->label($action));
        $name = 'audit-'.now(setting('timezone', config('app.timezone')))->format('Y-m-d-Hi').'.'.$format;

        return $format === 'csv' ? $export->csv($name) : $export->xlsx($name);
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
            ->orderBy('name')->get(['id', 'name']);

        return view('livewire.admin.audit', [
            'logs' => $logs,
            'labels' => $labels,
            'areas' => $areas,
            'actors' => $actors,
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
        $tz = setting('timezone', config('app.timezone'));

        return AuditLog::query()
            ->when(preg_match('/^[a-z0-9_]+$/', $this->area), fn (Builder $q) => $q->where('action', 'like', $this->area.'.%'))
            ->when($this->actor !== '' && ctype_digit($this->actor), fn (Builder $q) => $q->where('actor_user_id', (int) $this->actor))
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.str_replace(['%', '\\'], '', trim($this->search)).'%';
                $q->where(fn (Builder $w) => $w->where('action', 'like', $term)
                    ->orWhereHas('actor', fn ($a) => $a->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('target', fn ($t) => $t->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->when($this->day($this->from), fn (Builder $q, Carbon $d) => $q->where('created_at', '>=', $d->copy()->shiftTimezone($tz)->startOfDay()->utc()->format('Y-m-d H:i:s')))
            ->when($this->day($this->to), fn (Builder $q, Carbon $d) => $q->where('created_at', '<=', $d->copy()->shiftTimezone($tz)->endOfDay()->utc()->format('Y-m-d H:i:s')));
    }

    private function day(string $value): ?Carbon
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::createFromFormat('Y-m-d', $value) : null;

        return $date ?: null;
    }

    /** "Signed in" for auth.login; the raw action when there is no translation. */
    private function label(string $action): string
    {
        $key = 'admin.audit.actions.'.$action;
        $text = __($key);

        return is_string($text) && $text !== $key ? $text : $action;
    }

    private function authorizeView(): void
    {
        abort_unless(auth()->user()?->can('audit.view'), 403);
    }
}
