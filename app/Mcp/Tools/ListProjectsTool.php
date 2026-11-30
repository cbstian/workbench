<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lista los proyectos del espacio de trabajo a los que tienes acceso, con sus estados, prioridades, etiquetas e integrantes del equipo. Úsalo primero para conocer los nombres válidos al crear o editar tareas.')]
class ListProjectsTool extends WorkbenchTool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $projects = Project::query()
            ->visibleTo($this->user(), $this->workspace())
            ->search($validated['search'] ?? null)
            ->with(['client', 'statuses', 'priorities', 'taskLabels', 'members'])
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project): array => [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'description' => $project->description,
                'client' => $project->client?->name,
                'paused' => $project->isPaused(),
                'due_on' => $project->due_on?->toDateString(),
                'statuses' => $project->statuses->map(fn ($status): array => ['name' => $status->name, 'category' => $status->category->value, 'is_initial' => $status->is_initial])->values()->all(),
                'priorities' => $project->priorities->map(fn ($priority): array => ['name' => $priority->name, 'is_initial' => $priority->is_initial])->values()->all(),
                'labels' => $project->taskLabels->pluck('name')->values()->all(),
                'team' => $project->members->map(fn ($member): array => ['name' => $member->name, 'email' => $member->email])->values()->all(),
                'can_create_tasks' => $this->user()->can('create', [Task::class, $project]),
                'can_use_wiki' => $this->user()->can('viewProjectWiki', [Page::class, $project]),
                'url' => route('projects.show', $project),
            ]);

        return Response::json([
            'workspace' => $this->workspace()->name,
            'can_use_workspace_wiki' => $this->user()->can('viewWorkspaceWiki', [Page::class, $this->workspace()]),
            'projects' => $projects->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Texto para filtrar por nombre o descripción del proyecto.'),
        ];
    }
}
