<?php

namespace App\Mcp\Tools;

use App\Actions\Projects\CreateProject;
use App\Actions\Projects\SetProjectPause;
use App\Enums\ProjectPriorityLevel;
use App\Models\Project;
use App\Rules\ItemIconValue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea un proyecto en el espacio de trabajo de esta conexión, con los estados y prioridades por defecto y sin etiquetas. Úsala solo para un proyecto nuevo (revisa antes con list-projects que no exista). Solo el Super admin puede crear proyectos. El equipo inicial se indica con emails de admins o miembros del espacio; el Super admin no queda en el equipo salvo que su email esté en team.')]
class CreateProjectTool extends WorkbenchTool
{
    public function handle(Request $request, CreateProject $createProject, SetProjectPause $setProjectPause): Response
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'icon' => ['nullable', 'string', new ItemIconValue],
            'client' => ['nullable', 'string', 'max:255'],
            'is_visible_to_client' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'string', 'max:32'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'paused' => ['nullable', 'boolean'],
            'team' => ['nullable', 'array'],
            'team.*' => ['email'],
        ], [
            'due_on.date_format' => 'La fecha de término debe tener el formato AAAA-MM-DD.',
        ], [
            'name' => 'nombre',
            'description' => 'descripción',
            'icon' => 'icono',
            'client' => 'organización',
            'is_visible_to_client' => 'visible para el cliente',
            'priority' => 'prioridad',
            'due_on' => 'fecha de término',
            'paused' => 'en pausa',
            'team' => 'equipo',
            'team.*' => 'integrante',
        ]);

        $this->authorize('create', [Project::class, $this->workspace()], 'No tienes permiso para crear proyectos. Solo el Super admin del espacio puede crearlos.');

        $name = trim($validated['name']);

        if ($name === '') {
            throw new ToolError('El nombre es obligatorio.');
        }

        $sent = fn (string $key): bool => array_key_exists($key, $request->all());

        $project = $createProject->handle($this->workspace(), $this->user(), [
            'name' => $name,
            'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
            'icon' => $sent('icon') ? (filled($validated['icon'] ?? null) ? $validated['icon'] : null) : '📁',
            'client_id' => filled($validated['client'] ?? null) ? $this->findClient($validated['client'])->id : null,
            'is_visible_to_client' => (bool) ($validated['is_visible_to_client'] ?? false),
            'priority' => filled($validated['priority'] ?? null)
                ? $this->projectPriority($validated['priority'])->value
                : ProjectPriorityLevel::None->value,
            'due_on' => $validated['due_on'] ?? null,
        ], collect($validated['team'] ?? [])
            ->map(fn (string $email): int => $this->workspaceTeammate($email)->id)
            ->unique()
            ->values()
            ->all());

        $setProjectPause->handle($project, $this->user(), (bool) ($validated['paused'] ?? false));

        return Response::json($this->projectSummary($project));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nombre del proyecto.')->required(),
            'description' => $schema->string()->description('Descripción en Markdown.'),
            'icon' => $schema->string()->description('Emoji del proyecto, o un icono SVG: logo de tecnología "si:<slug de Simple Icons>" (p. ej. si:laravel) o icono técnico "tabler:<nombre de Tabler>" (p. ej. tabler:database). Si se omite, se usa 📁.'),
            'client' => $schema->string()->description('Nombre (o UUID) de una organización (client) de este espacio. Vacío para no asociarla.'),
            'is_visible_to_client' => $schema->boolean()->description('Si el cliente puede ver el proyecto en su portal.')->default(false),
            'priority' => $schema->string()->description('Prioridad del proyecto en el tablero: none, low, medium, high, urgent, o Ninguna, Baja, Media, Alta, Urgente.'),
            'due_on' => $schema->string()->description('Fecha de término del proyecto, formato AAAA-MM-DD.'),
            'paused' => $schema->boolean()->description('Crea el proyecto en pausa.')->default(false),
            'team' => $schema->array()->items($schema->string())->description('Emails de admins o miembros del espacio que forman el equipo inicial.'),
        ];
    }
}
