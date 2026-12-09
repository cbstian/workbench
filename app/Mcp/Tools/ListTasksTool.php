<?php

namespace App\Mcp\Tools;

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Busca tareas (y subtareas) en los proyectos a los que tienes acceso, filtrando por proyecto, responsable, categoría de estado o texto. Úsala para encontrar el UUID de una tarea o responder preguntas como «qué tiene pendiente X». Para el panorama de un proyecto (vencidas, por vencer, en curso) usa project-overview, que lo resuelve en una llamada. Por defecto excluye las cerradas (completadas o canceladas) y devuelve una línea por tarea (detail: compact); detail: full agrega etiquetas, fechas, recurrencia y enlace. La descripción y los comentarios están en get-task. Resultados paginados.')]
class ListTasksTool extends WorkbenchTool
{
    private const int DEFAULT_LIMIT = 50;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string'],
            'status_category' => ['nullable', Rule::enum(StatusCategory::class)],
            'assignee' => ['nullable', 'email'],
            'search' => ['nullable', 'string', 'max:255'],
            'include_closed' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'detail' => ['nullable', Rule::in(['compact', 'full'])],
        ], attributes: [
            'status_category' => 'categoría de estado',
            'assignee' => 'responsable',
        ]);

        $projectIds = isset($validated['project'])
            ? [$this->findProject($validated['project'])->id]
            : Project::query()->visibleTo($this->user(), $this->workspace())->pluck('id')->all();

        $limit = $validated['limit'] ?? self::DEFAULT_LIMIT;
        $page = $validated['page'] ?? 1;
        $search = $validated['search'] ?? null;
        $full = ($validated['detail'] ?? 'compact') === 'full';

        $query = Task::query()
            ->whereIn('project_id', $projectIds)
            ->where(fn (Builder $query) => $query->whereNull('parent_id')->orWhereHas('parent'))
            ->when(isset($validated['status_category']), fn (Builder $query) => $query->whereHas('status', fn (Builder $query) => $query->where('category', $validated['status_category'])))
            ->when(! isset($validated['status_category']) && ! ($validated['include_closed'] ?? false), fn (Builder $query) => $query->whereHas('status', fn (Builder $query) => $query->whereNotIn('category', [StatusCategory::Completed->value, StatusCategory::Cancelled->value])))
            ->when(isset($validated['assignee']), fn (Builder $query) => $query->whereHas('assignees', fn (Builder $query) => $query->whereRaw('lower(users.email) = ?', [mb_strtolower($validated['assignee'])])))
            ->when($search !== null, function (Builder $query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

                $query->where(fn (Builder $query) => $query
                    ->whereRaw("search_vector @@ plainto_tsquery('public.es_unaccent', ?)", [$search])
                    ->orWhereLike('name', $like, caseSensitive: false));
            });

        $total = (clone $query)->count();

        $tasks = $query
            ->with($full ? ['project', 'status', 'priority', 'assignees', 'labels', 'parent', 'recurrence'] : ['project', 'status', 'priority', 'assignees', 'parent'])
            ->orderBy('project_id')->orderBy('position')->orderBy('id')
            ->forPage($page, $limit)
            ->get();

        return Response::json([
            'total' => $total,
            'page' => $page,
            'has_more' => $page * $limit < $total,
            'tasks' => $tasks->map(fn (Task $task): array => $full ? $this->taskSummary($task) : $this->taskRow($task))->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto. Si se omite, busca en todos tus proyectos del espacio.'),
            'status_category' => $schema->string()->enum(array_column(StatusCategory::cases(), 'value'))->description('Filtra por categoría de estado. Si se indica, incluye cerradas de esa categoría.'),
            'assignee' => $schema->string()->description('Email de un responsable.'),
            'search' => $schema->string()->description('Texto a buscar en nombre y descripción.'),
            'include_closed' => $schema->boolean()->description('Incluir tareas completadas o canceladas.')->default(false),
            'limit' => $schema->integer()->description('Tareas por página (máximo 200).')->default(self::DEFAULT_LIMIT),
            'page' => $schema->integer()->description('Página, desde 1.')->default(1),
            'detail' => $schema->string()->enum(['compact', 'full'])->description('compact: una línea por tarea. full: agrega UUID del proyecto, etiquetas, fechas, recurrencia y enlace.')->default('compact'),
        ];
    }
}
