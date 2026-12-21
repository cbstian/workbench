<?php

namespace App\Livewire\Board;

use App\Actions\Board\ReorderBoardProject;
use App\Actions\Projects\SetProjectPause;
use App\Actions\Tasks\ManageTaskChecklist;
use App\Actions\Tasks\MoveTask;
use App\Enums\Permission;
use App\Enums\ProjectPriorityLevel;
use App\Livewire\Concerns\WithCurrentWorkspace;
use App\Livewire\Tasks\Checklist;
use App\Models\BoardProjectHide;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Shared workspace board: one row per visible project, one column per day
 * of the selected week (E11). A cell lists the tasks whose dates cover that
 * day; undated tasks stay off the board. Tasks are created and edited in
 * App\Livewire\Tasks\TaskPanel, so opening one does not re-render the grid.
 * Priority, pause and row order are shared; hiding a row is personal. Week
 * and filters live in the URL; the weekend toggle is saved on the user.
 *
 * Logic lives here; markup lives in resources/views/livewire/board/index.blade.php.
 */
#[Title('Pizarra')]
class Index extends Component
{
    use Interactions, WithCurrentWorkspace;

    /**
     * Monday of the visible week, as Y-m-d.
     */
    #[Url(as: 'semana')]
    public string $week = '';

    /**
     * Show Saturday and Sunday: a personal preference saved on the user
     * (users.board_weekend), so it survives reloads and new visits.
     */
    public bool $weekend = false;

    #[Url(as: 'sin_pausados', except: false)]
    public bool $hidePaused = false;

    #[Url(as: 'vencidos', except: false)]
    public bool $onlyOverdue = false;

    /**
     * Projects with no open task covering today.
     */
    #[Url(as: 'sin_tareas', except: false)]
    public bool $idleToday = false;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * Organizations (clients) whose projects the board shows; empty shows all.
     * Nullable items because a cleared x-select.styled may send null.
     *
     * @var list<int|string|null>
     */
    #[Url(as: 'organizaciones', except: [])]
    public ?array $clientIds = [];

    /**
     * Distraction-free view: the board covers the whole window, without the
     * sidebar, header, filters and legend. In the URL so a wall monitor can
     * bookmark it.
     */
    #[Url(as: 'enfoque', except: false)]
    public bool $focus = false;

    public bool $showHidden = false;

    /**
     * Short weekday names, indexed by Carbon's day of week.
     *
     * @var array<int, string>
     */
    private const WEEKDAYS = [
        Carbon::MONDAY => 'Lun',
        Carbon::TUESDAY => 'Mar',
        Carbon::WEDNESDAY => 'Mié',
        Carbon::THURSDAY => 'Jue',
        Carbon::FRIDAY => 'Vie',
        Carbon::SATURDAY => 'Sáb',
        Carbon::SUNDAY => 'Dom',
    ];

    /**
     * Client users have no board (E10). Everyone else sees the projects they may open.
     */
    public function mount(): void
    {
        $this->authorize('view-projects');

        $this->week = $this->monday()->toDateString();
        $this->weekend = (bool) auth()->user()->board_weekend;
    }

    /**
     * Remember the weekend toggle for the next visit.
     */
    public function updatedWeekend(): void
    {
        auth()->user()->update(['board_weekend' => $this->weekend]);
    }

    public function previousWeek(): void
    {
        $this->week = $this->monday()->subWeek()->toDateString();
    }

    public function nextWeek(): void
    {
        $this->week = $this->monday()->addWeek()->toDateString();
    }

    public function currentWeek(): void
    {
        $this->week = today()->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    public function setPriority(string $projectUuid, string $priority): void
    {
        $project = $this->project($projectUuid);
        $this->authorize('update', $project);

        $level = ProjectPriorityLevel::tryFrom($priority);
        abort_unless($level instanceof ProjectPriorityLevel, 422);

        $project->update(['priority' => $level]);

        unset($this->rows);
    }

    public function setDueDate(string $projectUuid, ?string $date): void
    {
        $project = $this->project($projectUuid);
        $this->authorize('update', $project);

        $dueOn = null;

        if (filled($date)) {
            $dueOn = $this->day($date);
            abort_unless($dueOn instanceof Carbon, 422);
        }

        $project->update(['due_on' => $dueOn?->toDateString()]);

        unset($this->rows);
    }

    public function togglePause(string $projectUuid): void
    {
        $project = $this->project($projectUuid);
        $this->authorize('update', $project);

        app(SetProjectPause::class)->handle($project, auth()->user(), ! $project->isPaused());

        unset($this->rows);
    }

    /**
     * Place a project at $position among the rows currently on screen.
     *
     * The resulting order is shared. Neighbors are the rows in view, so a
     * filtered board reorders within that filter.
     */
    public function reorderProjects(int|string $projectId, int $position): void
    {
        $project = Project::query()
            ->visibleTo(auth()->user(), $this->workspace)
            ->findOrFail((int) $projectId);

        $this->authorize('update', $project);

        /** @var SupportCollection<int, Project> $shown */
        $shown = $this->rows
            ->map(fn (array $row): Project => $row['project'])
            ->reject(fn (Project $other): bool => $other->id === $project->id)
            ->values();

        $position = max(0, min($position, $shown->count()));

        app(ReorderBoardProject::class)->handle(
            $project,
            $shown->get($position - 1)?->id,
            $shown->get($position)?->id,
        );

        unset($this->rows);
    }

    /**
     * Quick status change from a task on the board, without opening the panel.
     * The task goes to the end of that status column, like a kanban drop.
     */
    public function setTaskStatus(string $taskUuid, int|string $statusId): void
    {
        $task = $this->editableTask($taskUuid);

        if ($task === null) {
            return;
        }

        $status = ProjectStatus::query()
            ->where('project_id', $task->project_id)
            ->findOrFail((int) $statusId);

        if ($task->status_id !== $status->id) {
            app(MoveTask::class)->handle($task, auth()->user(), $status, null, null);
            $this->toast()->success('Estado actualizado', '«'.e($task->name).'» quedó en '.e($status->name).'.')->send();
        }

        unset($this->rows);
        $this->dispatch('tasks-changed');
    }

    /**
     * Tick or untick a checklist item from the board's quick checklist menu.
     * Returns the task's checklist so the open menu shows the saved state.
     *
     * @return list<array{id: int, body: string, done: bool}>
     */
    public function toggleChecklistItem(string $taskUuid, int|string $itemId): array
    {
        $task = $this->editableTask($taskUuid);

        if ($task !== null) {
            $item = $task->checklistItems()->findOrFail((int) $itemId);
            app(ManageTaskChecklist::class)->setDone($item, auth()->user(), ! $item->isDone());
            unset($this->rows);
        }

        return $this->checklistOf($taskUuid);
    }

    /**
     * Add an item from the board's quick checklist menu. Returns the checklist.
     *
     * @return list<array{id: int, body: string, done: bool}>
     */
    public function addChecklistItem(string $taskUuid, string $body): array
    {
        $body = trim($body);
        $task = $this->editableTask($taskUuid);

        if ($task !== null && $body !== '' && mb_strlen($body) <= 255) {
            if ($task->checklistItems()->count() >= Checklist::MAX_ITEMS) {
                $this->toast()->warning('La lista admite hasta '.Checklist::MAX_ITEMS.' ítems.')->send();
            } else {
                app(ManageTaskChecklist::class)->add($task, $body);
                unset($this->rows);
            }
        }

        return $this->checklistOf($taskUuid);
    }

    public function hideProject(string $projectUuid): void
    {
        $project = $this->project($projectUuid);
        $this->authorize('view', $project);

        BoardProjectHide::query()->firstOrCreate([
            'user_id' => auth()->id(),
            'project_id' => $project->id,
        ]);

        unset($this->rows, $this->hiddenProjects);

        $this->toast()->success('Proyecto oculto', 'Solo deja de verse en tu pizarra.')->send();
    }

    public function showProject(string $projectUuid): void
    {
        $project = $this->project($projectUuid);
        $this->authorize('view', $project);

        BoardProjectHide::query()
            ->where('user_id', auth()->id())
            ->where('project_id', $project->id)
            ->delete();

        unset($this->rows, $this->hiddenProjects);
    }

    /**
     * Monday of the week in the URL, or of today when the value is empty or invalid.
     */
    public function monday(): Carbon
    {
        try {
            $date = $this->week !== '' ? Carbon::parse($this->week) : today();
        } catch (InvalidFormatException) {
            $date = today();
        }

        return $date->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /**
     * @return SupportCollection<int, Carbon>
     */
    #[Computed]
    public function days(): SupportCollection
    {
        $start = $this->monday();
        $count = $this->weekend ? 7 : 5;

        return collect(range(0, $count - 1))
            ->map(fn (int $offset): Carbon => $start->copy()->addDays($offset));
    }

    #[Computed]
    public function weekLabel(): string
    {
        $start = $this->days->first();
        $end = $this->days->last();

        return $start->translatedFormat('j M').' – '.$end->translatedFormat('j M Y');
    }

    /**
     * Shared order, pause, priority and due date: whoever may edit the projects.
     */
    #[Computed]
    public function canReorder(): bool
    {
        $user = auth()->user();

        return $user->ownsWorkspace($this->workspace)
            || $user->hasWorkspacePermission($this->workspace, Permission::ProjectsUpdate);
    }

    /**
     * Ids of the projects on screen where the user may create tasks (TaskPolicy::create),
     * resolved once so cells need no query.
     *
     * @return array<int, true>
     */
    #[Computed]
    public function creatableProjectIds(): array
    {
        $user = auth()->user();
        $ids = $this->rows->map(fn (array $row): int => $row['project']->id)->all();

        if (! $user->ownsWorkspace($this->workspace)) {
            $ids = $user->hasWorkspacePermission($this->workspace, Permission::TasksCreate)
                ? array_values(array_intersect($ids, $user->projectIdsIn($this->workspace)))
                : [];
        }

        return array_fill_keys($ids, true);
    }

    /**
     * Ids of the projects on screen where the user may edit at least some
     * tasks, so the quick status menu shows only there. TaskPolicy::update
     * still decides each change.
     *
     * @return array<int, true>
     */
    #[Computed]
    public function editableProjectIds(): array
    {
        $user = auth()->user();
        $ids = $this->rows->map(fn (array $row): int => $row['project']->id)->all();

        if (! $user->ownsWorkspace($this->workspace)) {
            $canEdit = $user->hasWorkspacePermission($this->workspace, Permission::TasksUpdateAny)
                || $user->hasWorkspacePermission($this->workspace, Permission::TasksUpdateAssigned);

            $ids = $canEdit ? array_values(array_intersect($ids, $user->projectIdsIn($this->workspace))) : [];
        }

        return array_fill_keys($ids, true);
    }

    /**
     * Statuses of the projects on screen where the user may edit tasks, in
     * their order, for the quick status menu.
     *
     * @return array<int, list<array{id: int, name: string, color: string|null}>>
     */
    #[Computed]
    public function statusesByProject(): array
    {
        $ids = array_keys($this->editableProjectIds);

        if ($ids === []) {
            return [];
        }

        return ProjectStatus::query()
            ->whereIn('project_id', $ids)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'project_id', 'name', 'color', 'position'])
            ->groupBy('project_id')
            ->map(fn (SupportCollection $statuses): array => $statuses
                ->map(fn (ProjectStatus $status): array => ['id' => $status->id, 'name' => $status->name, 'color' => $status->color])
                ->values()
                ->all())
            ->all();
    }

    /**
     * Projects the user hid, so they can show them again.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function hiddenProjects(): Collection
    {
        return Project::query()
            ->visibleTo(auth()->user(), $this->workspace)
            ->whereHas('boardHides', fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->orderBy('name')
            ->get(['id', 'uuid', 'name', 'icon', 'workspace_id']);
    }

    /**
     * One row per project still on the board after the active filters, with
     * the dated tasks that cover each visible day.
     *
     * @return SupportCollection<int, array{
     *     project: Project,
     *     openOverdue: int,
     *     cells: array<string, array{tasks: list<Task>, idle: bool}>
     * }>
     */
    #[Computed]
    public function rows(): SupportCollection
    {
        $today = today()->toDateString();

        $projects = Project::query()
            ->visibleTo(auth()->user(), $this->workspace)
            ->whereDoesntHave('boardHides', fn (Builder $query) => $query->where('user_id', auth()->id()))
            ->when($this->hidePaused, fn (Builder $query) => $query->whereNull('paused_at'))
            ->when($this->selectedClientIds() !== [], fn (Builder $query) => $query->whereIn('client_id', $this->selectedClientIds()))
            ->search($this->search)
            ->select(['id', 'uuid', 'workspace_id', 'client_id', 'name', 'icon', 'priority', 'due_on', 'paused_at', 'board_position'])
            ->with('client:id,name')
            ->withCount(['tasks as open_overdue_tasks_count' => fn (Builder $query) => $query->openPastDue()])
            ->onBoard()
            ->get();

        if ($this->onlyOverdue) {
            $projects = $projects->filter(fn (Project $project): bool => $project->isOverdue()
                || (int) $project->open_overdue_tasks_count > 0);
        }

        if ($this->idleToday) {
            $busyToday = $projects->isEmpty() ? [] : Task::query()
                ->whereIn('project_id', $projects->modelKeys())
                ->whereNull('completed_at')
                ->coveringDays($today, $today)
                ->distinct()
                ->pluck('project_id')
                ->flip()
                ->all();

            $projects = $projects->filter(fn (Project $project): bool => ! $project->isPaused() && ! isset($busyToday[$project->id]));
        }

        $projects = $projects->values();
        $days = $this->days->map(fn (Carbon $day): string => $day->toDateString())->all();

        $tasks = $projects->isEmpty() ? collect() : Task::query()
            ->whereIn('project_id', $projects->modelKeys())
            ->coveringDays($days[0], $days[count($days) - 1])
            ->select(['id', 'uuid', 'project_id', 'parent_id', 'recurrence_id', 'status_id', 'priority_id', 'name', 'starts_on', 'ends_on', 'completed_at', 'position'])
            ->with([
                'status:id,name,color,category',
                'priority:id,name,color,position',
                'parent:id,name',
            ])
            ->with(['checklistItems:id,task_id,body,position,completed_at'])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (Task $task): int => (int) $task->priority?->position)
            ->groupBy('project_id');

        return $projects->map(function (Project $project) use ($tasks, $days, $today): array {
            $cells = array_fill_keys($days, ['tasks' => [], 'idle' => false]);

            foreach ($tasks->get($project->id, []) as $task) {
                $from = ($task->starts_on ?? $task->ends_on)->toDateString();
                $to = ($task->ends_on ?? $task->starts_on)->toDateString();

                foreach ($days as $day) {
                    if ($day >= $from && $day <= $to) {
                        $cells[$day]['tasks'][] = $task;
                    }
                }
            }

            if (! $project->isPaused()) {
                foreach ($cells as $day => $cell) {
                    $cells[$day]['idle'] = $day <= $today
                        && ! collect($cell['tasks'])->contains(fn (Task $task): bool => $task->completed_at === null);
                }
            }

            return [
                'project' => $project,
                'openOverdue' => (int) $project->open_overdue_tasks_count,
                'cells' => $cells,
            ];
        });
    }

    /**
     * A task was created, edited or removed in the task panel.
     */
    #[On('tasks-changed')]
    public function refreshTasks(): void
    {
        unset($this->rows, $this->creatableProjectIds, $this->editableProjectIds, $this->statusesByProject);
    }

    public function weekday(Carbon $day): string
    {
        return self::WEEKDAYS[$day->dayOfWeek];
    }

    /**
     * Organizations of the projects the user may see on the board.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function clientOptions(): array
    {
        $clientIds = Project::query()
            ->visibleTo(auth()->user(), $this->workspace)
            ->whereNotNull('client_id')
            ->distinct()
            ->pluck('client_id')
            ->all();

        return Client::query()
            ->whereKey($clientIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Client $client): array => ['label' => $client->name, 'value' => $client->id])
            ->all();
    }

    public function render(): View
    {
        return view('livewire.board.index');
    }

    /**
     * Valid organization ids from the URL-bound filter.
     *
     * @return list<int>
     */
    private function selectedClientIds(): array
    {
        return array_values(array_unique(array_map('intval', array_filter($this->clientIds ?? [], 'is_numeric'))));
    }

    /**
     * A task of a project the user sees, when they may edit it; otherwise
     * null after a warning toast.
     */
    private function editableTask(string $uuid): ?Task
    {
        $task = $this->visibleTask($uuid);

        if (auth()->user()->cannot('update', $task)) {
            $this->toast()->warning('No puedes cambiar esta tarea', 'Solo la editan los admins del proyecto y quienes la tienen asignada.')->send();

            return null;
        }

        return $task;
    }

    private function visibleTask(string $uuid): Task
    {
        return Task::query()
            ->whereIn('project_id', Project::query()->visibleTo(auth()->user(), $this->workspace)->select('id'))
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * @return list<array{id: int, body: string, done: bool}>
     */
    private function checklistOf(string $taskUuid): array
    {
        return self::checklistPayload($this->visibleTask($taskUuid)->checklistItems()->get());
    }

    /**
     * Checklist items as the quick checklist menu reads them.
     *
     * @param  iterable<TaskChecklistItem>  $items
     * @return list<array{id: int, body: string, done: bool}>
     */
    public static function checklistPayload(iterable $items): array
    {
        $payload = [];

        foreach ($items as $item) {
            $payload[] = ['id' => $item->id, 'body' => $item->body, 'done' => $item->isDone()];
        }

        return $payload;
    }

    private function project(string $uuid): Project
    {
        return Project::query()
            ->visibleTo(auth()->user(), $this->workspace)
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    private function day(string $date): ?Carbon
    {
        try {
            $day = Carbon::createFromFormat('Y-m-d', $date);
        } catch (InvalidFormatException) {
            return null;
        }

        if (! $day instanceof Carbon || $day->format('Y-m-d') !== $date) {
            return null;
        }

        return $day->startOfDay();
    }
}
