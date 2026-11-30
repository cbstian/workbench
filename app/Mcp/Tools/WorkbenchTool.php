<?php

namespace App\Mcp\Tools;

use App\Mcp\McpContext;
use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectPriority;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskLabel;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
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
     * Short description of a task for tool responses.
     *
     * @return array<string, mixed>
     */
    protected function taskSummary(Task $task): array
    {
        $task->loadMissing(['project', 'status', 'priority', 'assignees', 'labels', 'parent']);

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
            'url' => route('tasks.show', $task),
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
