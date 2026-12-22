<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Models\ConnectedApp;
use App\Services\Alerts\Alerts;
use Livewire\Component;

/** The "Connected apps" card on the settings page. The secret of a connection is shown once, when it is made. */
class ConnectedApps extends Component
{
    use AuthorizesAdmin;

    public string $name = '';

    public string $key = '';

    /** The secret just made, to copy; gone after the page is left. */
    public ?string $secret = null;

    public ?string $secretFor = null;

    public function mount(): void
    {
        $this->allow('settings.manage');
    }

    public function add(Alerts $alerts): void
    {
        $this->allow('settings.manage');
        [$app, $secret] = $alerts->connect($this->name, $this->key);
        $this->reveal($app, $secret);
        $this->reset('name', 'key');
    }

    public function rotate(int $id, Alerts $alerts): void
    {
        $this->allow('settings.manage');
        $app = ConnectedApp::findOrFail($id);
        $this->reveal($app, $alerts->rotate($app));
    }

    public function toggle(int $id, Alerts $alerts): void
    {
        $this->allow('settings.manage');
        $app = ConnectedApp::findOrFail($id);
        $alerts->setEnabled($app, ! $app->enabled);
    }

    public function remove(int $id, Alerts $alerts): void
    {
        $this->allow('settings.manage');
        $alerts->disconnect(ConnectedApp::findOrFail($id));
        $this->reset('secret', 'secretFor');
    }

    private function reveal(ConnectedApp $app, string $secret): void
    {
        $this->secret = $secret;
        $this->secretFor = $app->name;
    }

    public function render(Alerts $alerts)
    {
        $this->allow('settings.manage');
        $apps = ConnectedApp::withCount(['alerts' => fn ($q) => $q->where('expires_at', '>', now())])->orderBy('name')->get();

        return view('livewire.admin.connected-apps', [
            'apps' => $apps,
            'refusals' => $apps->mapWithKeys(fn (ConnectedApp $app) => [$app->id => $alerts->refusal($app)]),
            'unknownCall' => $alerts->unknownCall(),
            'hubUrl' => rtrim((string) config('app.url'), '/'),
        ]);
    }
}
