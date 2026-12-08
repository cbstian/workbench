<?php

namespace App\Livewire\Tasks;

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\DeleteTask;
use App\Livewire\Concerns\WithTaskOptions;
use App\Livewire\Concerns\WithTaskRecurrence;
use App\Livewire\Forms\TaskForm;
use App\Livewire\Forms\TaskRecurrenceForm;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskRecurrence;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Task page (F-06, F-07): its data, subtasks of one level and history.
 *
 * Everybody on the project team sees it; only users who may edit it (admins,
 * or a member assigned to it or to its parent) change it (RN-23, A-17).
 */
class Show extends Component
{
    use Interactions, WithTaskOptions, WithTaskRecurrence;

    public Task $task;

    public TaskForm $form;

    /**
     * Repetition of a root task outside any series.
     */
    public TaskRecurrenceForm $recurrence;

    public string $newSubtaskName = '';

    public function mount(): void
    {
        $this->authorize('view', $this->task);

        $currentWorkspace = app(CurrentWorkspace::class);

        if ($currentWorkspace->get()?->id !== $this->task->workspace_id) {
            $currentWorkspace->switchTo($this->task->project->workspace);
        }

        $this->form->setTask($this->task);
        $this->recurrence->startOn($this->form->starts_on ?? $this->form->ends_on);
    }

    protected function taskOptionsProject(): Project
    {
        return $this->task->project;
    }

    #[Computed]
    public function canEdit(): bool
    {
        return auth()->user()->can('update', $this->task);
    }

    /**
     * Series that created this task, if any.
     */
    #[Computed]
    public function taskRecurrence(): ?TaskRecurrence
    {
        return $this->task->recurrence;
    }

    /**
     * Whether the form offers to repeat the task: an editable root task outside any series.
     */
    #[Computed]
    public function canRepeat(): bool
    {
        return $this->task->parent_id === null && $this->task->recurrence_id === null && $this->canEdit
            && auth()->user()->can('create', [TaskRecurrence::class, $this->task->project]);
    }

    /**
     * The series panel changed or removed this task's series.
     */
    #[On('recurrences-changed')]
    public function refreshRecurrence(): void
    {
        $this->task->refresh();
        unset($this->taskRecurrence, $this->canRepeat, $this->activities);
    }

    #[Computed]
    public function canAddSubtasks(): bool
    {
        return auth()->user()->can('addSubtask', $this->task);
    }

    /**
     * @return Collection<int, Task>
     */
    #[Computed]
    public function subtasks(): Collection
    {
        return $this->task->subtasks()->with(['status', 'assignees:id,name'])->get();
    }

    /**
     * History, newest first (RN-08).
     *
     * @return Collection<int, TaskActivity>
     */
    #[Computed]
    public function activities(): Collection
    {
        return $this->task->activities()->with('user:id,name')->latest('created_at')->latest('id')->limit(100)->get();
    }

    /**
     * Comments and attachments change the history (child components).
     */
    #[On('task-activity-changed')]
    public function refreshActivities(): void
    {
        unset($this->activities);
    }

    public function save(): void
    {
        $this->authorize('update', $this->task);

        $repeat = $this->recurrence->repeats && $this->canRepeat;

        if ($repeat) {
            $this->form->validate();

            if (! $this->validateTaskRecurrence()) {
                return;
            }
        }

        $this->form->update(auth()->user());
        $this->task->refresh();

        if ($repeat) {
            $this->startRecurrenceFrom($this->task);
            $this->task->refresh();
            $this->recurrence->reset();
        }

        unset($this->activities, $this->taskRecurrence, $this->canRepeat);
        $this->toast()->success('Tarea guardada', $repeat ? 'Se repetirá: '.e($this->taskRecurrence?->schedule()->describe($this->taskRecurrence->max_occurrences) ?? '').'.' : null)->send();
    }

    /**
     * New subtask with its creator as assignee (CreateTask adds them to the team if needed).
     */
    public function addSubtask(): void
    {
        $this->authorize('addSubtask', $this->task);

        $validated = $this->validate(
            ['newSubtaskName' => ['required', 'string', 'max:255']],
            attributes: ['newSubtaskName' => 'nombre de la subtarea'],
        );

        app(CreateTask::class)->handle(
            $this->task->project,
            auth()->user(),
            ['name' => trim($validated['newSubtaskName'])],
            [(int) auth()->id()],
            parent: $this->task,
        );

        $this->newSubtaskName = '';
        unset($this->subtasks, $this->activities);
    }

    public function confirmDelete(): void
    {
        $this->dialog()
            ->question('¿Enviar «'.e($this->task->name).'» a la papelera?', $this->task->parent_id === null
                ? 'Sus subtareas se ocultan con ella. Puedes restaurarla desde la papelera.'
                : 'Puedes restaurarla desde la papelera.')
            ->confirm('Enviar a la papelera', 'delete')
            ->cancel('Cancelar')
            ->send();
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->task);

        $parent = $this->task->parent;
        app(DeleteTask::class)->handle($this->task, auth()->user());

        $this->toast()->success('Tarea enviada a la papelera')->flash()->send();

        $parent !== null
            ? $this->redirectRoute('tasks.show', $parent, navigate: true)
            : $this->redirectRoute('projects.show', $this->task->project, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.tasks.show')->title($this->task->name);
    }
}
