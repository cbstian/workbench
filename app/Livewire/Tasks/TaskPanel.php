<?php

namespace App\Livewire\Tasks;

use App\Actions\Tasks\DeleteTask;
use App\Actions\Tasks\ManageTaskChecklist;
use App\Actions\Tasks\MoveTaskToCategory;
use App\Actions\Tasks\StoreTaskAttachment;
use App\Enums\StatusCategory;
use App\Livewire\Concerns\WithTaskOptions;
use App\Livewire\Concerns\WithTaskRecurrence;
use App\Livewire\Forms\TaskForm;
use App\Livewire\Forms\TaskRecurrenceForm;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRecurrence;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use TallStackUi\Traits\Interactions;

/**
 * Side panel (slide from the right) to create a task or open one, shared by
 * every task view: the project tasks, the Tasks page and the board. It lives
 * apart from the view, so opening a task does not re-render it; after any
 * change it dispatches `tasks-changed` and the view reloads its tasks.
 *
 * Open it with the browser events `task-panel-create` ({ project, status?,
 * date? }) and `task-panel-open` ({ task }). The task page (tasks.show) stays
 * the canonical address of a task; the panel links to it.
 *
 * Logic lives here; markup lives in resources/views/livewire/tasks/task-panel.blade.php.
 */
class TaskPanel extends Component
{
    use Interactions, WithFileUploads, WithTaskOptions, WithTaskRecurrence;

    public TaskForm $form;

    /**
     * Repetition of a new task, or of an open task outside any series.
     */
    public TaskRecurrenceForm $recurrence;

    public bool $show = false;

    #[Locked]
    public ?int $projectId = null;

    /**
     * Task open in the panel, or null while creating one.
     */
    #[Locked]
    public ?int $taskId = null;

    /**
     * Bumped on every opening, so the description editor, the attachments and
     * the comments are replaced instead of keeping the previous task.
     */
    #[Locked]
    public int $formVersion = 0;

    /**
     * Files picked while creating a task, stored once it exists.
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $pendingUploads = [];

    /**
     * Checklist items written while creating a task, stored once it exists.
     *
     * @var list<string>
     */
    public array $pendingChecklist = [];

    /**
     * New task in a project, optionally in a status (kanban column) and on a
     * day (board cell, both dates). The signed-in user starts as its assignee;
     * saving it adds them to the team if needed (RN-23).
     */
    #[On('task-panel-create')]
    public function create(string $project, int|string|null $status = null, ?string $date = null): void
    {
        $project = Project::query()->where('uuid', $project)->firstOrFail();
        $this->authorize('create', [Task::class, $project]);

        $this->form->setProject($project);
        $this->form->assignee_ids = [(int) auth()->id()];

        if ($status !== null && $project->statuses()->whereKey((int) $status)->exists()) {
            $this->form->status_id = (int) $status;
        }

        if ($date !== null && ($day = $this->day($date)) !== null) {
            $this->form->starts_on = $day;
            $this->form->ends_on = $day;
        }

        $this->recurrence->startOn($this->form->starts_on);
        $this->load($project, null);
    }

    /**
     * Open a task. Whoever sees it may open it; only those who may update it
     * get editable fields (A-17).
     */
    #[On('task-panel-open')]
    public function edit(string $task): void
    {
        $task = Task::query()->where('uuid', $task)->firstOrFail();
        $this->authorize('view', $task);

        $this->form->setTask($task);
        $this->recurrence->startOn($this->form->starts_on ?? $this->form->ends_on);
        $this->load($task->project, $task);
    }

    /**
     * The series panel takes over: both are slides from the right.
     */
    #[On('recurrence-panel-open')]
    public function yieldToRecurrencePanel(): void
    {
        $this->show = false;
    }

    #[Computed]
    public function project(): ?Project
    {
        return $this->projectId === null ? null : Project::query()->find($this->projectId);
    }

    #[Computed]
    public function task(): ?Task
    {
        return $this->taskId === null ? null : Task::query()->with(['status:id,name,color,category', 'parent:id,uuid,name'])->find($this->taskId);
    }

    /**
     * Series the open task belongs to, with its trashed state ignored.
     */
    #[Computed]
    public function taskRecurrence(): ?TaskRecurrence
    {
        return $this->task?->recurrence;
    }

    /**
     * Whether the form offers to repeat the task: a new task, or a root task
     * outside any series.
     */
    #[Computed]
    public function canRepeat(): bool
    {
        $task = $this->task;

        if ($task === null) {
            return $this->project !== null && auth()->user()->can('create', [TaskRecurrence::class, $this->project]);
        }

        return $task->parent_id === null && $task->recurrence_id === null && $this->canEdit
            && auth()->user()->can('create', [TaskRecurrence::class, $task->project]);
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

            $repeat = $this->recurrence->repeats && $this->canRepeat;

            if ($repeat) {
                $this->form->validate();

                if (! $this->validateTaskRecurrence()) {
                    return;
                }
            }

            $this->form->update(auth()->user());

            if ($repeat) {
                $this->startRecurrenceFrom($this->task->fresh());
                $this->finish('Tarea guardada', 'Se repetirá: '.e($this->recurrencePreview['summary'] ?? '').'.');

                return;
            }

            $this->finish('Tarea guardada');

            return;
        }

        $project = $this->project ?? abort(404);
        $this->authorize('create', [Task::class, $project]);

        $this->validate(
            [
                'pendingUploads' => ['array', 'max:10'],
                'pendingUploads.*' => ['file', 'max:'.Attachments::MAX_KILOBYTES],
                'pendingChecklist' => ['array', 'max:'.Checklist::MAX_ITEMS],
                'pendingChecklist.*' => ['string', 'max:255'],
            ],
            ['pendingUploads.*.max' => 'Cada archivo puede pesar hasta 10 MB.'],
            ['pendingUploads' => 'adjuntos', 'pendingUploads.*' => 'adjunto', 'pendingChecklist' => 'lista de verificación', 'pendingChecklist.*' => 'ítem'],
        );

        $repeat = $this->recurrence->repeats && $this->canRepeat;

        if ($repeat && ! $this->validateTaskRecurrence()) {
            return;
        }

        $summary = $repeat ? $this->recurrencePreview['summary'] : null;
        $task = $this->form->store(auth()->user());
        $attached = $this->storePendingUploads($task);
        $this->storePendingChecklist($task);

        if ($repeat) {
            $this->startRecurrenceFrom($task);
        }

        $this->finish('Tarea creada', '«'.e($task->name).'» quedó en '.e($task->status->name).match ($attached) {
            0 => '.',
            1 => ', con 1 adjunto.',
            default => ", con {$attached} adjuntos.",
        }.($summary !== null ? ' Se repetirá: '.e($summary).'.' : ''));
    }

    /**
     * Remove a file picked for the new task (x-upload delete button).
     *
     * @param  array{temporary_name: string}  $content
     */
    public function deleteUpload(array $content): void
    {
        $this->pendingUploads = array_values(array_filter(
            $this->pendingUploads,
            function (TemporaryUploadedFile $upload) use ($content): bool {
                if ($upload->getFilename() !== $content['temporary_name']) {
                    return true;
                }

                rescue(fn () => $upload->delete(), report: false);

                return false;
            },
        ));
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
        return view('livewire.tasks.task-panel');
    }

    protected function taskOptionsProject(): Project
    {
        return $this->project ?? abort(404);
    }

    /**
     * A new task offers its creator as assignee even before they join the team.
     */
    protected function taskOptionsCreator(): ?int
    {
        return $this->taskId === null ? (int) auth()->id() : null;
    }

    private function load(Project $project, ?Task $task): void
    {
        $this->form->resetValidation();
        $this->recurrence->resetValidation();
        $this->resetValidation(['pendingUploads', 'recurrence.repeats']);
        $this->projectId = $project->id;
        $this->taskId = $task?->id;
        $this->pendingUploads = [];
        $this->pendingChecklist = [];
        $this->formVersion++;
        unset($this->project, $this->task, $this->canEdit, $this->canRepeat, $this->taskRecurrence, $this->recurrencePreview);
        unset($this->statusOptions, $this->priorityOptions, $this->assigneeOptions, $this->labelOptions);

        $this->show = true;
    }

    private function finish(string $title, ?string $description = null): void
    {
        $this->show = false;
        $this->dispatch('tasks-changed');
        $this->toast()->success($title, $description)->send();
    }

    /**
     * Store the files picked while creating, if the creator may attach to the
     * new task. Returns how many were stored.
     */
    private function storePendingUploads(Task $task): int
    {
        $uploads = $this->pendingUploads;
        $this->pendingUploads = [];

        if ($uploads === [] || auth()->user()->cannot('collaborate', $task)) {
            return 0;
        }

        foreach ($uploads as $upload) {
            app(StoreTaskAttachment::class)->handle($task, auth()->user(), $upload);
        }

        return count($uploads);
    }

    /**
     * Store the checklist items written while creating the task.
     */
    private function storePendingChecklist(Task $task): void
    {
        $items = array_filter(array_map(fn (mixed $body): string => trim((string) $body), $this->pendingChecklist), fn (string $body): bool => $body !== '');
        $this->pendingChecklist = [];

        foreach ($items as $body) {
            app(ManageTaskChecklist::class)->add($task, $body);
        }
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
