<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\CreateTaskLabel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea una etiqueta de tarea en un proyecto. No hay etiquetas por defecto. Úsala solo cuando la etiqueta que necesitas no existe; las existentes salen en project-overview o list-projects (detail: full), por nombre.')]
class CreateLabelTool extends WorkbenchTool
{
    public function handle(Request $request, CreateTaskLabel $createTaskLabel): Response
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'name' => ['required', 'string', 'max:64'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'color.regex' => 'El color debe tener el formato #RRGGBB.',
        ], [
            'project' => 'proyecto',
            'name' => 'nombre',
            'color' => 'color',
        ]);

        $project = $this->findProject($validated['project']);
        $this->authorize('configure', $project, 'No tienes permiso para configurar etiquetas de este proyecto.');

        $name = trim($validated['name']);

        if ($name === '') {
            throw new ToolError('El nombre es obligatorio.');
        }

        $this->assertUniqueName($project->taskLabels(), $name, 'Ya existe una etiqueta con ese nombre en este proyecto.');

        $label = $createTaskLabel->handle($project, $name, $validated['color'] ?? null);

        return Response::json([
            'project' => $project->uuid,
            'name' => $label->name,
            'color' => $label->color,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto.')->required(),
            'name' => $schema->string()->description('Nombre de la etiqueta.')->required(),
            'color' => $schema->string()->description('Color en formato #RRGGBB.'),
        ];
    }
}
