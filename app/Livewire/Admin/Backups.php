<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\AuthorizesAdmin;
use App\Services\Backup\Backup;
use Livewire\Component;
use Throwable;

/** Backups: is there a recent one, where are they, make one now, download one. Restoring is only done on the command line, on purpose. */
class Backups extends Component
{
    use AuthorizesAdmin;

    public ?string $error = null;

    public function runNow(Backup $backup): void
    {
        $this->allow('settings.manage');
        $this->error = null;
        try {
            $result = $backup->create('admin');
        } catch (Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notify(__('admin.backups.done', ['name' => $result['name']]));
    }

    public function render(Backup $backup)
    {
        $this->allow('settings.manage');

        return view('livewire.admin.backups', [
            'files' => array_filter($backup->list(), fn ($f) => ! $f['safety']), 'last' => $backup->last(), 'age' => $backup->ageDays(),
            'enabled' => (bool) config('portal.backup.enabled'), 'encrypts' => filled(config('portal.backup.password')), 'copyTo' => (string) config('portal.backup.copy_to'),
            'keep' => (int) config('portal.backup.keep'), 'dir' => $backup->dir(), 'canEncrypt' => Backup::encryptionAvailable(), 'stale' => (int) config('portal.backup.stale_days'),
        ])->title(__('admin.backups.title'));
    }
}
