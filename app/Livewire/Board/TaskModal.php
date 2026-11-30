<?php

namespace App\Livewire\Board;

use App\Actions\Tasks\DeleteTask;
use App\Actions\Tasks\MoveTaskToCategory;
use App\Enums\StatusCategory;
use App\Livewire\Concerns\WithCurrentWorkspace;
use App\Livewire\Concerns\WithTaskOptions;
use App\Livewire\Forms\TaskForm;
use App\Models\Project;
use App\Models\Task;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Create and edit board tasks in a modal. It lives apart from the board so
 * opening a task does not re-render the grid; after a change it dispatches
 * `board-tasks-changed` and the board reloads its rows.
 *
 * Logic lives here; markup lives in resources/views/livewire/board/task-modal.blade.php.
 */
class TaskModal extends Component
{
    use Interactions, WithCurrentWorkspace, WithTaskOptions;

    public TaskForm $form;

    public bool $open = false;

    #[Locked]
    public ?int $projectId = null;

    #[Locked]
    public ?int $taskId = null;

    /**
     * Bumped whenever the form loads another task, so the description editor is replaced.
     */
    public int $formVersion = 0;

    /**
     * New task on a board cell: the day prefills both dates. A team member
     * starts as its assignee, so a member can keep editing it (RN-23).
     */
    #[On('board-task-create')]
    public function create(string $project, string $date): void
    {
        $project = $this->visibleProject($project);
        $this->authorize('create', [Task::class, $project]);

        $day = $this->day($date);
        abort_if($day === null, 422);

        $this->form->setProject($project);
        $this->form->starts_on = $day;
        $this->form->ends_on = $day;

        if (auth()->user()->isOnTeamOf($project)) {
            $this->form->assignee_ids = [auth()->id()];
        }

        $this->load($project, null);
    }

    /**
     * Open a task shown on the board. Whoever sees it may open it; only those
     * who may update it get editable fields (A-17).
     */
    #[On('board-task-open')]
    public function edit(string $task): void
    {
        $task = Task::query()
            ->where('workspace_id', $this->workspace->id)
            ->where('uuid', $task)
            ->firstOrFail();

        $this->authorize('view', $task);

        $this->form->setTask($task);
        $this->load($task->project, $task);
    }

    #[Computed]
    public function project(): ?Project
    {
        return $this->projectId === null ? null : Project::query()->find($this->projectId);
    }

    #[Computed]
    public function task(): ?Task
    {
        return $this->taskId === null ? null : Task::query()->with(['status:id,name,color,category', 'parent:id,name'])->find($this->taskId);
    }

    #[Computed]
    public function canEdit(): bool
    {
        return $this->task === null || auth()->user()->can('update', $this->task);
    }

    public function save(): void
    {
        if ($this->task !== null) {
            $this->authorize('update', $this->task);

            $this->form->update(auth()->user());
            $this->finish('Tarea guardada');

            return;
        }

        $project = $this->project ?? abort(404);
        $this->authorize('create', [Task::class, $project]);

        $task = $this->form->store(auth()->user());
        $this->finish('Tarea creada', '«'.e($task->name).'» quedó en '.e($task->status->name).'.');
    }

    /**
     * Close or reopen the task in one click, using the project's first status of that category.
     */
    public function toggleCompleted(): void
    {
        $task = $this->task ?? abort(404);
        $this->authorize('update', $task);

        $closing = $task->completed_at === null;
        $status = app(MoveTaskToCategory::class)->handle(
            $task,
            auth()->user(),
            $closing ? StatusCategory::Completed : StatusCategory::Unstarted,
        );

        if ($status === null) {
            $this->toast()->warning('El proyecto no tiene un estado para ese cambio.')->send();

            return;
        }

        $this->finish($closing ? 'Tarea completada' : 'Tarea reabierta');
    }

    public function confirmDelete(): void
    {
        $task = $this->task ?? abort(404);
        $this->authorize('delete', $task);

        $this->dialog()
            ->question('¿Enviar «'.e($task->name).'» a la papelera?', $task->parent_id === null
                ? 'Sus subtareas se ocultan con ella. Puedes restaurarla desde la papelera.'
                : 'Puedes restaurarla desde la papelera.')
            ->confirm('Enviar a la papelera', 'delete')
            ->cancel('Cancelar')
            ->send();
    }

    public function delete(): void
    {
        $task = $this->task ?? abort(404);
        $this->authorize('delete', $task);

        app(DeleteTask::class)->handle($task, auth()->user());

        $this->finish('Tarea enviada a la papelera');
    }

    public function render(): View
    {
        return view('livewire.board.task-modal');
    }

    protected function taskOptionsProject(): Project
    {
        return $this->project ?? abort(404);
    }

    private function load(Project $project, ?Task $task): void
    {
        $this->form->resetValidation();
        $this->projectId = $project->id;
        $this->taskId = $task?->id;
        $this->formVersion++;
        unset($this->project, $this->task, $this->canEdit);
        unset($this->statusOptions, $this->priorityOptions, $this->assigneeOptions, $this->labelOptions);

        $this->open = true;
    }

    private function finish(string $title, ?string $description = null): void
    {
        $this->open = false;
        $this->dispatch('board-tasks-changed');
        $this->toast()->success($title, $description)->send();
    }

    private function visibleProject(string $uuid): Project
    {
        return Project::query()
            ->visibleTo(auth()->user(), $this->workspace)
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    private function day(string $date): ?string
    {
        try {
            $day = Carbon::createFromFormat('Y-m-d', $date);
        } catch (InvalidFormatException) {
            return null;
        }

        return $day instanceof Carbon && $day->format('Y-m-d') === $date ? $date : null;
    }
}
