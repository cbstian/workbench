<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\SetProjectPause;
use App\Rules\ItemIconValue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Edita los datos de un proyecto: nombre, descripción, icono, organización, prioridad, fecha de término, pausa o visibilidad para el cliente. No toca sus tareas, estados ni equipo. Solo cambian los campos que envíes. Para quitar la descripción, el icono, la organización (client) o la fecha de término, envía null. La prioridad del proyecto es la del tablero (none, low, medium, high, urgent), distinta de las prioridades de las tareas.')]
class UpdateProjectTool extends WorkbenchTool
{
    public function handle(Request $request, SetProjectPause $setProjectPause): Response
    {
        $validated = $request->validate([
            'project' => ['required', 'string'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'icon' => ['nullable', 'string', new ItemIconValue],
            'client' => ['nullable', 'string', 'max:255'],
            'is_visible_to_client' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'string', 'max:32'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'paused' => ['nullable', 'boolean'],
        ], [
            'due_on.date_format' => 'La fecha de término debe tener el formato AAAA-MM-DD.',
        ], [
            'project' => 'proyecto',
            'name' => 'nombre',
            'description' => 'descripción',
            'icon' => 'icono',
            'client' => 'organización',
            'is_visible_to_client' => 'visible para el cliente',
            'priority' => 'prioridad',
            'due_on' => 'fecha de término',
            'paused' => 'en pausa',
        ]);

        $project = $this->findProject($validated['project']);
        $this->authorize('update', $project, 'No tienes permiso para editar este proyecto.');

        $sent = fn (string $key): bool => array_key_exists($key, $request->all());

        if ($sent('name') && trim((string) $validated['name']) === '') {
            throw new ToolError('El nombre es obligatorio.');
        }

        if ($sent('priority') && ! filled($validated['priority'] ?? null)) {
            throw new ToolError('La prioridad no puede quedar vacía. Usa none, low, medium, high o urgent.');
        }

        $project->update([
            'name' => $sent('name') ? trim((string) $validated['name']) : $project->name,
            'description' => $sent('description') ? (filled($validated['description'] ?? null) ? $validated['description'] : null) : $project->description,
            'icon' => $sent('icon') ? (filled($validated['icon'] ?? null) ? $validated['icon'] : null) : $project->icon,
            'client_id' => $sent('client') ? (filled($validated['client'] ?? null) ? $this->findClient($validated['client'])->id : null) : $project->client_id,
            'is_visible_to_client' => $sent('is_visible_to_client') ? (bool) ($validated['is_visible_to_client'] ?? false) : $project->is_visible_to_client,
            'priority' => $sent('priority') ? $this->projectPriority((string) $validated['priority'])->value : $project->priority->value,
            'due_on' => $sent('due_on') ? ($validated['due_on'] ?? null) : $project->due_on?->toDateString(),
        ]);

        $setProjectPause->handle(
            $project,
            $this->user(),
            $sent('paused') ? (bool) ($validated['paused'] ?? false) : $project->isPaused(),
        );

        return Response::json($this->projectSummary($project->refresh()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto.')->required(),
            'name' => $schema->string()->description('Nuevo nombre.'),
            'description' => $schema->string()->description('Descripción en Markdown. null para vaciarla.'),
            'icon' => $schema->string()->description('Emoji del proyecto, o un icono SVG "si:<slug>" (logo, p. ej. si:docker) o "tabler:<nombre>" (p. ej. tabler:server). null para quitarlo.'),
            'client' => $schema->string()->description('Nombre (o UUID) de una organización (client) de este espacio. null para desasociarla.'),
            'is_visible_to_client' => $schema->boolean()->description('Si el cliente puede ver el proyecto en su portal.'),
            'priority' => $schema->string()->description('Prioridad del proyecto en el tablero: none, low, medium, high, urgent, o su nombre en español.'),
            'due_on' => $schema->string()->description('Fecha de término, formato AAAA-MM-DD. null para quitarla.'),
            'paused' => $schema->boolean()->description('true para pausar el proyecto, false para reanudarlo.'),
        ];
    }
}
