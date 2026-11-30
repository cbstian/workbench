<?php

namespace App\Livewire\Concerns;

/**
 * Mount checks access once; this re-checks it on every later request of the
 * component. A user who lost access meanwhile (project hidden, page no longer
 * shared, removed from the client…) is sent to their home page and gets no
 * more data, without having to reload.
 */
trait LeavesWhenAccessIsLost
{
    abstract protected function stillHasAccess(): bool;

    public function hydrateLeavesWhenAccessIsLost(): void
    {
        if ($this->stillHasAccess()) {
            return;
        }

        $this->skipRender();
        $this->redirectRoute('dashboard', navigate: true);
    }
}
