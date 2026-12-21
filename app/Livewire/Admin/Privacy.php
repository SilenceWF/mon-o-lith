<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Audit;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\ErasureLedger;
use App\Services\Privacy\Offboarding;
use App\Support\Privacy as Retention;
use App\Support\PrivacyInventory;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Privacy and data: what the Hub keeps about people and for how long, the retention periods, people who left, producing
 * a person's data on request and checking that the audit trail was not tampered with. For whoever is responsible for data protection.
 */
class Privacy extends Component
{
    use AuthorizesAdmin;

    /** @var array<string, int|string> */
    public array $values = [];

    public string $find = '';

    public string $findVisitor = '';

    public ?string $auditResult = null;

    public function mount(Retention $retention): void
    {
        $this->allow('settings.manage');
        $this->load($retention);
    }

    private function load(Retention $retention): void
    {
        foreach (array_keys(Retention::RETENTION) as $key) {
            $this->values[$key] = $retention->value($key);
        }
    }

    public function saveRetention(Retention $retention): void
    {
        $this->allow('settings.manage');
        $rules = [];
        foreach (Retention::RETENTION as $key => $r) {
            $rules["values.$key"] = ['required', 'integer', $r['min'] === 0 ? 'min:0' : 'min:'.$r['min'], 'max:'.$r['max']];
        }
        $this->validate($rules, [], collect(array_keys(Retention::RETENTION))->mapWithKeys(fn ($k) => ["values.$k" => __('privacy.retention.'.$k)])->all());

        $before = collect(array_keys(Retention::RETENTION))->mapWithKeys(fn ($k) => [$k => $retention->value($k)])->all();
        $retention->save($this->values);
        $this->load($retention);
        Audit::log('privacy.retention_changed', null, ['before' => $before, 'after' => collect($this->values)->map(fn ($v) => (int) $v)->all()]);
        $this->notify(__('privacy.admin.saved'));
    }

    public function resetRetention(Retention $retention): void
    {
        $this->allow('settings.manage');
        $retention->reset();
        $this->load($retention);
        Audit::log('privacy.retention_reset');
        $this->notify(__('privacy.admin.reset_done'));
    }

    public function anonymise(int $id, Anonymiser $anonymiser): void
    {
        $this->allow('settings.manage');
        try {
            $anonymiser->anonymise(User::findOrFail($id), auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->notify($e->getMessage());

            return;
        }
        $this->notify(__('privacy.admin.anonymised'));
    }

    /** A visitor asks to be forgotten: their record is deleted now instead of at the end of the retention period. */
    public function eraseVisitor(int $id): void
    {
        $this->allow('settings.manage');
        $ids = Visitor::findOrFail($id)->days()->pluck('id')->all();
        Visitor::whereIn('id', $ids)->delete();
        foreach ($ids as $each) {
            app(ErasureLedger::class)->record(ErasureLedger::VISITOR, $each);
        }
        Audit::log('privacy.visitor_erased', null, ['visitor' => $id, 'days' => count($ids)]);
        $this->notify(__('privacy.admin.visitor_erased'));
    }

    public function verifyAudit(): void
    {
        $this->allow('settings.manage');
        $broken = Audit::firstBrokenLink();
        $this->auditResult = $broken ? __('privacy.admin.audit_broken', ['id' => $broken]) : __('privacy.admin.audit_ok');
    }

    public function render(Retention $retention)
    {
        $this->allow('settings.manage');
        $term = trim($this->find);
        $people = $term === '' ? collect() : User::whereNull('anonymised_at')->where(fn ($q) => $q->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('email', 'like', '%'.addcslashes($term, '%_\\').'%'))->orderBy('name')->limit(8)->get(['id', 'name', 'email', 'is_active']);

        $visitorTerm = trim($this->findVisitor);
        $like = '%'.addcslashes($visitorTerm, '%_\\').'%';
        $visitors = mb_strlen($visitorTerm) < 3 ? collect() : Visitor::with('host:id,name')->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('company', 'like', $like)->orWhere('email', 'like', $like))
            ->orderByDesc('expected_on')->limit(60)->get()->unique(fn (Visitor $v) => $v->pass_id ?? 'v'.$v->id)->take(10)->values();

        $leavers = User::where('is_active', false)->whereNull('anonymised_at')->orderBy('deactivated_at')->limit(100)->get(['id', 'name', 'email', 'deactivated_at', 'is_active', 'anonymised_at']);

        return view('livewire.admin.privacy', [
            'rows' => PrivacyInventory::rows(), 'retention' => $retention, 'definitions' => Retention::RETENTION,
            'leavers' => $leavers, 'offboarding' => app(Offboarding::class)->forMany($leavers),
            'anonymisedCount' => User::whereNotNull('anonymised_at')->count(), 'people' => $people, 'visitors' => $visitors,
        ])->title(__('privacy.admin.title'));
    }
}
