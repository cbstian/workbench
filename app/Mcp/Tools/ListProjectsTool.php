<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lista los proyectos del espacio de trabajo a los que tienes acceso. Úsala para empezar: ubicar un proyecto y su UUID o ver de un vistazo cómo va cada uno. Por defecto (detail: summary) cada proyecto trae su estado (state: active, paused, overdue, completed, empty), avance de tareas, organización, prioridad y fecha de término; con detail: full trae además sus estados, prioridades de tarea, etiquetas e integrantes del equipo, que son los nombres válidos al crear o editar tareas. Para un solo proyecto, project-overview entrega ese detalle junto con sus tareas pendientes. Al Super admin también le muestra las organizaciones (clients) del espacio.')]
class ListProjectsTool extends WorkbenchTool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'detail' => ['nullable', Rule::in(['summary', 'full'])],
        ]);

        $full = ($validated['detail'] ?? 'summary') === 'full';

        $projects = Project::query()
            ->visibleTo($this->user(), $this->workspace())
            ->search($validated['search'] ?? null)
            ->with($full ? ['client', 'statuses', 'priorities', 'taskLabels', 'members'] : ['client'])
            ->withTaskCounts()
            ->orderBy('name')
            ->get()
            ->map(fn (Project $project): array => $full ? $this->projectSummary($project) : $this->projectRow($project));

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
            'detail' => $schema->string()->enum(['summary', 'full'])->description('summary: una línea por proyecto. full: agrega estados, prioridades de tarea, etiquetas, equipo y permisos de cada proyecto.')->default('summary'),
        ];
    }
}
