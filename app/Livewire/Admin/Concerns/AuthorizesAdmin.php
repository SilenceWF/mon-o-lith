<?php

namespace App\Livewire\Admin\Concerns;

/**
 * Livewire actions can be called by anyone who can open the page, one by one, so every action
 * checks its own permission on the server. (Hiding a button is not access control.)
 */
trait AuthorizesAdmin
{
    protected function allow(string $permission): void
    {
        abort_unless(auth()->user()?->can($permission), 403);
    }

    protected function notify(string $text): void
    {
        $this->dispatch('toast', text: $text);
    }
}
