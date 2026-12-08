<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use App\Models\TaskRecurrence;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Recurring task series of one project, in its settings. Each one opens in
 * the series panel (Tasks\RecurrencePanel). A series is created by turning
 * on "Repetir" in a task.
 */
class TaskRecurrences extends Component
{
    #[Locked]
    public Project $project;

    public function mount(): void
    {
        $this->authorize('configure', $this->project);
    }

    /**
     * @return Collection<int, TaskRecurrence>
     */
    #[Computed]
    public function recurrences(): Collection
    {
        return $this->project->taskRecurrences()
            ->orderByRaw('paused_at is not null, next_occurrence_on is null, next_occurrence_on')
            ->orderBy('name')
            ->get();
    }

    #[On('recurrences-changed')]
    public function refresh(): void
    {
        unset($this->recurrences);
    }

    public function render(): View
    {
        return view('livewire.projects.task-recurrences');
    }
}
