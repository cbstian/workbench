<?php

namespace App\Mcp\Tools;

use App\Enums\CommentThread;
use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\TaskComment;
use App\Support\Mentions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Panorama de un proyecto en una sola llamada: sus datos y flujo (estados, prioridades de tarea, etiquetas y equipo, los nombres válidos para crear o editar tareas), tareas abiertas por estado, tareas vencidas, por vencer y en curso, cuántas no tienen responsable y los últimos comentarios internos. Úsala para preguntas como «¿cómo va el proyecto?», para preparar un resumen o reporte, o antes de crear o reorganizar tareas, en vez de encadenar list-projects, list-tasks y get-task. Las tareas vienen en una línea; el detalle de una está en get-task.')]
class ProjectOverviewTool extends WorkbenchTool
{
    private const int TASKS = 15;

    private const int COMMENTS = 10;

    private const int DEFAULT_UPCOMING_DAYS = 14;

    public function handle(Request $request, Mentions $mentions): Response
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'upcoming_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ], attributes: [
            'upcoming_days' => 'días hacia adelante',
        ]);

        $project = $this->findProject($validated['project']);
        $upcomingDays = $validated['upcoming_days'] ?? self::DEFAULT_UPCOMING_DAYS;
        $today = today()->toDateString();

        return Response::json([
            'project' => $this->projectSummary($project),
            'open_tasks_by_status' => $this->openTasksByStatus($project),
            'unassigned_open_tasks' => $this->openTasks($project)->whereNull('parent_id')->whereDoesntHave('assignees')->count(),
            'overdue' => $this->taskList(
                $this->openTasks($project)->openPastDue()->orderBy('ends_on'),
            ),
            'due_soon' => [
                'until' => today()->addDays($upcomingDays)->toDateString(),
                ...$this->taskList(
                    $this->openTasks($project)
                        ->whereBetween('ends_on', [$today, today()->addDays($upcomingDays)->toDateString()])
                        ->orderBy('ends_on'),
                ),
            ],
            'in_progress' => $this->taskList(
                $this->openTasks($project)
                    ->whereHas('status', fn (Builder $query) => $query->where('category', StatusCategory::Started->value))
                    ->orderByRaw('ends_on is null')->orderBy('ends_on')->orderBy('position'),
            ),
            'recent_comments' => $this->recentComments($project, $mentions),
        ]);
    }

    /**
     * Open tasks and subtasks of the project, leaving out subtasks whose parent is in the trash.
     *
     * @return Builder<Task>
     */
    private function openTasks(Project $project): Builder
    {
        return Task::query()
            ->where('project_id', $project->id)
            ->whereNull('completed_at')
            ->where(fn (Builder $query) => $query->whereNull('parent_id')->orWhereHas('parent'));
    }

    /**
     * Open root tasks per status, in board order. Closed statuses are left out.
     *
     * @return list<array{status: string, category: string, count: int}>
     */
    private function openTasksByStatus(Project $project): array
    {
        $counts = $this->openTasks($project)
            ->whereNull('parent_id')
            ->selectRaw('status_id, count(*) as aggregate')
            ->groupBy('status_id')
            ->pluck('aggregate', 'status_id');

        return $project->statuses
            ->reject(fn (ProjectStatus $status): bool => in_array($status->category, [StatusCategory::Completed, StatusCategory::Cancelled], true))
            ->map(fn (ProjectStatus $status): array => [
                'status' => $status->name,
                'category' => $status->category->value,
                'count' => (int) ($counts[$status->id] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * The first tasks of a query with how many there are in all.
     *
     * @param  Builder<Task>  $query
     * @return array{total: int, tasks: list<array<string, mixed>>}
     */
    private function taskList(Builder $query): array
    {
        return [
            'total' => (clone $query)->count(),
            'tasks' => $query
                ->with(['project', 'status', 'priority', 'assignees', 'parent'])
                ->limit(self::TASKS)
                ->get()
                ->map(fn (Task $task): array => $this->taskRow($task))
                ->all(),
        ];
    }

    /**
     * Latest internal comments on the tasks of the project, newest first.
     *
     * @return list<array{task: array{uuid: string, name: string}, author: string|null, body: string, created_at: string|null}>
     */
    private function recentComments(Project $project, Mentions $mentions): array
    {
        $comments = TaskComment::query()
            ->where('thread', CommentThread::Internal->value)
            ->whereHas('task', fn (Builder $query) => $query->where('project_id', $project->id))
            ->with(['task', 'user'])
            ->latest()
            ->limit(self::COMMENTS)
            ->get();

        $names = $mentions->names($comments->pluck('body'));

        return $comments->map(fn (TaskComment $comment): array => [
            'task' => ['uuid' => $comment->task->uuid, 'name' => $comment->task->name],
            'author' => $comment->user?->name,
            'body' => $mentions->toPlain($comment->body, $names),
            'created_at' => $comment->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto (lo entrega list-projects).')->required(),
            'upcoming_days' => $schema->integer()->description('Días hacia adelante para «por vencer» (máximo 90).')->default(self::DEFAULT_UPCOMING_DAYS),
        ];
    }
}
