<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\CreateProjectStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea un estado de tarea en un proyecto. La categoría es el significado fijo (backlog, unstarted, started, completed, cancelled); el nombre es libre. El estado nuevo no reemplaza al inicial. Úsala solo cuando el flujo del proyecto necesita una columna nueva; los estados existentes salen en project-overview o list-projects (detail: full).')]
class CreateProjectStatusTool extends WorkbenchTool
{
    public function handle(Request $request, CreateProjectStatus $createProjectStatus): Response
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'name' => ['required', 'string', 'max:64'],
            'category' => ['required', 'string'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'color.regex' => 'El color debe tener el formato #RRGGBB.',
        ], [
            'project' => 'proyecto',
            'name' => 'nombre',
            'category' => 'categoría',
            'color' => 'color',
        ]);

        $project = $this->findProject($validated['project']);
        $this->authorize('configure', $project, 'No tienes permiso para configurar estados de este proyecto.');

        $name = trim($validated['name']);

        if ($name === '') {
            throw new ToolError('El nombre es obligatorio.');
        }

        $this->assertUniqueName($project->statuses(), $name, 'Ya existe un estado con ese nombre en este proyecto.');

        $status = $createProjectStatus->handle($project, $name, $this->statusCategory($validated['category']), $validated['color'] ?? null);

        return Response::json([
            'project' => $project->uuid,
            'name' => $status->name,
            'category' => $status->category->value,
            'color' => $status->color,
            'is_initial' => $status->is_initial,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto.')->required(),
            'name' => $schema->string()->description('Nombre del estado.')->required(),
            'category' => $schema->string()->description('Categoría: backlog, unstarted, started, completed o cancelled. También se acepta su nombre en español.')->required(),
            'color' => $schema->string()->description('Color en formato #RRGGBB.'),
        ];
    }
}
