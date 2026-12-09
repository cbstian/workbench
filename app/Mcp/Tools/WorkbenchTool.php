<?php

namespace App\Mcp\Tools;

use App\Enums\ProjectPriorityLevel;
use App\Enums\StatusCategory;
use App\Mcp\McpContext;
use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectPriority;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskLabel;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Tool;

/**
 * Shared lookups of the Workbench MCP tools. Everything is scoped to the
 * workspace of the connection and authorized with the web app's policies;
 * an unknown or forbidden record raises a ToolError with an actionable message.
 */
abstract class WorkbenchTool extends Tool
{
    protected function context(): McpContext
    {
        return app(McpContext::class);
    }

    protected function user(): User
    {
        return $this->context()->user;
    }

    protected function workspace(): Workspace
    {
        return $this->context()->workspace;
    }

    protected function findProject(string $uuid): Project
    {
        $project = Project::query()
            ->visibleTo($this->user(), $this->workspace())
            ->where('uuid', $uuid)
            ->first();

        if ($project === null || $this->user()->cannot('view', $project)) {
            throw new ToolError("No encontré el proyecto «{$uuid}» o no tienes acceso. Usa list-projects para ver los proyectos disponibles.");
        }

        return $project;
    }

    protected function findTask(string $uuid): Task
    {
        $task = Task::query()
            ->where('workspace_id', $this->workspace()->id)
            ->where('uuid', $uuid)
            ->first();

        if ($task === null || $this->user()->cannot('view', $task)) {
            throw new ToolError("No encontré la tarea «{$uuid}» o no tienes acceso. Usa list-tasks para buscarla.");
        }

        return $task;
    }

    protected function findPage(string $uuid): Page
    {
        $page = Page::query()
            ->where('workspace_id', $this->workspace()->id)
            ->where('uuid', $uuid)
            ->first();

        if ($page === null || $this->user()->cannot('view', $page)) {
            throw new ToolError("No encontré la página «{$uuid}» o no tienes acceso. Usa list-wiki-pages para verlas.");
        }

        return $page;
    }

    protected function authorize(string $ability, mixed $arguments, string $message): void
    {
        if ($this->user()->cannot($ability, $arguments)) {
            throw new ToolError($message);
        }
    }

    protected function findStatus(Project $project, string $name): ProjectStatus
    {
        return $this->byName($project->statuses()->get(), $name)
            ?? throw new ToolError("El proyecto no tiene el estado «{$name}». Estados disponibles: {$this->names($project->statuses()->get())}.");
    }

    protected function findPriority(Project $project, string $name): ProjectPriority
    {
        return $this->byName($project->priorities()->get(), $name)
            ?? throw new ToolError("El proyecto no tiene la prioridad «{$name}». Prioridades disponibles: {$this->names($project->priorities()->get())}.");
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    protected function labelIds(Project $project, array $names): array
    {
        $labels = TaskLabel::query()->where('project_id', $project->id)->get();

        return collect($names)
            ->map(fn (string $name): int => $this->byName($labels, $name)?->id
                ?? throw new ToolError("El proyecto no tiene la etiqueta «{$name}». Etiquetas disponibles: {$this->names($labels)}."))
            ->unique()->values()->all();
    }

    /**
     * Team members of the project, by email.
     *
     * @param  list<string>  $emails
     * @return list<int>
     */
    protected function assigneeIds(Project $project, array $emails): array
    {
        $members = $project->members()->get();

        return collect($emails)
            ->map(fn (string $email): int => $members->first(fn (User $user): bool => strcasecmp($user->email, trim($email)) === 0)?->id
                ?? throw new ToolError("«{$email}» no es integrante del equipo del proyecto. Integrantes: {$members->pluck('email')->implode(', ')}."))
            ->unique()->values()->all();
    }

    /**
     * A client of this workspace, by name or UUID.
     */
    protected function findClient(string $nameOrUuid): Client
    {
        $clients = $this->workspace()->clients()->orderBy('name')->get();

        $client = $clients->first(fn (Client $client): bool => $client->uuid === $nameOrUuid
            || mb_strtolower($client->name) === mb_strtolower(trim($nameOrUuid)));

        if ($client === null) {
            throw new ToolError("No encontré la organización (client) «{$nameOrUuid}» en este espacio. Organizaciones: {$this->names($clients)}.");
        }

        return $client;
    }

    /**
     * An admin or member of this workspace, by email. Client users and people
     * from other workspaces are not eligible for a project team (RN-18, RN-26).
     */
    protected function workspaceTeammate(string $email): User
    {
        $members = $this->workspace()->members()->wherePivotIn('role', ['admin', 'member'])->get();

        return $members->first(fn (User $user): bool => strcasecmp($user->email, trim($email)) === 0)
            ?? throw new ToolError("«{$email}» no es admin ni miembro de este espacio de trabajo. Solo se agregan usuarios que ya pertenecen al espacio.");
    }

    protected function projectPriority(string $value): ProjectPriorityLevel
    {
        $needle = mb_strtolower(trim($value));

        foreach (ProjectPriorityLevel::cases() as $level) {
            if ($needle === $level->value || $needle === mb_strtolower($level->label())) {
                return $level;
            }
        }

        throw new ToolError("La prioridad «{$value}» no es válida. Usa none, low, medium, high o urgent (o Ninguna, Baja, Media, Alta, Urgente).");
    }

    protected function statusCategory(string $value): StatusCategory
    {
        $needle = mb_strtolower(trim($value));

        foreach (StatusCategory::cases() as $category) {
            if ($needle === $category->value || $needle === mb_strtolower($category->label())) {
                return $category;
            }
        }

        throw new ToolError('La categoría «'.$value.'» no es válida. Usa backlog, unstarted, started, completed o cancelled.');
    }

    /**
     * @param  HasMany<ProjectStatus, Project>|HasMany<TaskLabel, Project>  $relation
     */
    protected function assertUniqueName(HasMany $relation, string $name, string $message): void
    {
        $taken = $relation->getQuery()
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->exists();

        if ($taken) {
            throw new ToolError($message);
        }
    }

    /**
     * Project description shared by list, create and update.
     *
     * @return array<string, mixed>
     */
    protected function projectSummary(Project $project): array
    {
        $project->loadMissing(['client', 'statuses', 'priorities', 'taskLabels', 'members']);
        $this->loadTaskCounts($project);
        $state = $project->state();

        return [
            'uuid' => $project->uuid,
            'name' => $project->name,
            'description' => $project->description,
            'icon' => $project->icon,
            'client' => $project->client?->name,
            'priority' => $project->priority->value,
            'is_visible_to_client' => $project->is_visible_to_client,
            'paused' => $project->isPaused(),
            'due_on' => $project->due_on?->toDateString(),
            'state' => $state->value,
            'state_label' => $state->label(),
            'tasks' => [
                'total' => (int) $project->getAttribute('tasks_count'),
                'closed' => (int) $project->getAttribute('closed_tasks_count'),
                'overdue' => (int) $project->getAttribute('open_overdue_tasks_count'),
            ],
            'statuses' => $project->statuses->map(fn ($status): array => [
                'name' => $status->name,
                'category' => $status->category->value,
                'is_initial' => $status->is_initial,
            ])->values()->all(),
            'priorities' => $project->priorities->map(fn ($priority): array => [
                'name' => $priority->name,
                'is_initial' => $priority->is_initial,
            ])->values()->all(),
            'labels' => $project->taskLabels->pluck('name')->values()->all(),
            'team' => $project->members->map(fn ($member): array => [
                'name' => $member->name,
                'email' => $member->email,
            ])->values()->all(),
            'can_create_tasks' => $this->user()->can('create', [Task::class, $project]),
            'can_use_wiki' => $this->user()->can('viewProjectWiki', [Page::class, $project]),
            'url' => route('projects.show', $project),
        ];
    }

    /**
     * One line of a project for compact lists: identity, state and progress,
     * without its workflow (statuses, priorities, labels) or team.
     *
     * @return array<string, mixed>
     */
    protected function projectRow(Project $project): array
    {
        $this->loadTaskCounts($project);
        $state = $project->state();

        return [
            'uuid' => $project->uuid,
            'name' => $project->name,
            'client' => $project->client?->name,
            'priority' => $project->priority->value,
            'due_on' => $project->due_on?->toDateString(),
            'state' => $state->value,
            'tasks' => [
                'total' => (int) $project->getAttribute('tasks_count'),
                'closed' => (int) $project->getAttribute('closed_tasks_count'),
                'overdue' => (int) $project->getAttribute('open_overdue_tasks_count'),
            ],
        ];
    }

    /**
     * Root-task counts behind the project state, when the query did not load
     * them with withTaskCounts().
     */
    private function loadTaskCounts(Project $project): void
    {
        if (array_key_exists('tasks_count', $project->getAttributes())) {
            return;
        }

        $counts = Project::query()->whereKey($project->id)->withTaskCounts()->first(['id']);

        foreach (['tasks_count', 'closed_tasks_count', 'open_overdue_tasks_count'] as $attribute) {
            $project->setAttribute($attribute, (int) $counts?->getAttribute($attribute));
        }
    }

    /**
     * Short description of a task for tool responses.
     *
     * @return array<string, mixed>
     */
    protected function taskSummary(Task $task): array
    {
        $task->loadMissing(['project', 'status', 'priority', 'assignees', 'labels', 'parent', 'recurrence']);
        $recurrence = $task->recurrence;

        return [
            'uuid' => $task->uuid,
            'name' => $task->name,
            'project' => ['uuid' => $task->project->uuid, 'name' => $task->project->name],
            'parent_task' => $task->parent?->uuid,
            'status' => $task->status?->name,
            'status_category' => $task->status?->category->value,
            'priority' => $task->priority?->name,
            'assignees' => $task->assignees->pluck('email')->values()->all(),
            'labels' => $task->labels->pluck('name')->values()->all(),
            'starts_on' => $task->starts_on?->toDateString(),
            'ends_on' => $task->ends_on?->toDateString(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'recurrence' => $recurrence === null ? null : [
                'schedule' => $recurrence->schedule()->describe($recurrence->max_occurrences),
                'paused' => $recurrence->isPaused(),
                'finished' => $recurrence->isFinished(),
                'next_occurrence_on' => $recurrence->next_occurrence_on?->toDateString(),
            ],
            'url' => route('tasks.show', $task),
        ];
    }

    /**
     * One line of a task for compact lists. get-task gives the rest.
     *
     * @return array<string, mixed>
     */
    protected function taskRow(Task $task): array
    {
        $task->loadMissing(['project', 'status', 'priority', 'assignees', 'parent']);

        return [
            'uuid' => $task->uuid,
            'name' => $task->name,
            'project' => $task->project->name,
            'parent_task' => $task->parent?->uuid,
            'status' => $task->status?->name,
            'priority' => $task->priority?->name,
            'assignees' => $task->assignees->pluck('email')->values()->all(),
            'ends_on' => $task->ends_on?->toDateString(),
            'recurring' => $task->recurrence_id !== null,
        ];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Collection<int, TModel>  $models
     * @return TModel|null
     */
    private function byName(Collection $models, string $name): mixed
    {
        return $models->first(fn ($model): bool => mb_strtolower(trim($model->name)) === mb_strtolower(trim($name)));
    }

    /**
     * @param  Collection<int, Model>  $models
     */
    private function names(Collection $models): string
    {
        return $models->pluck('name')->implode(', ') ?: '(ninguno)';
    }
}
