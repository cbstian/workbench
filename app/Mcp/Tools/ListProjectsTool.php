<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lista los proyectos del espacio de trabajo a los que tienes acceso, con su estado (state: active, paused, overdue, completed, empty) y avance de tareas, sus estados, prioridades de tarea, etiquetas, prioridad del proyecto e integrantes del equipo; y, para el Super admin, las organizaciones (clients) del espacio. Úsalo primero para conocer los nombres válidos al crear o editar tareas.')]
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
            ->withTaskCounts()
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project): array => $this->projectSummary($project));

        return Response::json([
            'workspace' => $this->workspace()->name,
            'can_use_workspace_wiki' => $this->user()->can('viewWorkspaceWiki', [Page::class, $this->workspace()]),
            'organizations' => $this->organizations(),
            'projects' => $projects->all(),
        ]);
    }

    /**
     * Organizations (clients) of the workspace, for whoever manages them.
     *
     * @return list<array{uuid: string, name: string, can_use_wiki: bool}>
     */
    private function organizations(): array
    {
        if ($this->user()->cannot('viewAny', [Client::class, $this->workspace()])) {
            return [];
        }

        return $this->workspace()->clients()->orderBy('name')->get()
            ->map(fn (Client $client): array => [
                'uuid' => $client->uuid,
                'name' => $client->name,
                'can_use_wiki' => $this->user()->can('viewClientWiki', [Page::class, $client]),
            ])
            ->values()
            ->all();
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
