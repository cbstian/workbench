<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\CreateTask;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea una tarea en un proyecto, o una subtarea si indicas parent_task (solo un nivel). Estado, prioridad y etiquetas van por nombre; responsables por email de integrantes del equipo. Sin estado ni prioridad se usan los iniciales del proyecto. Si no conoces los nombres válidos, consúltalos antes con project-overview o list-projects (detail: full); si un nombre no existe, el error lista los disponibles.')]
class CreateTaskTool extends WorkbenchTool
{
    public function handle(Request $request, CreateTask $createTask): Response
    {
        $validated = $request->validate([
            ...TaskFields::rules(),
            'project' => ['required_without:parent_task', 'nullable', 'string'],
            'parent_task' => ['nullable', 'string'],
            'name' => ['required', 'string', 'max:255'],
        ], TaskFields::messages(), TaskFields::attributes());

        $parent = null;

        if (isset($validated['parent_task'])) {
            $parent = $this->findTask($validated['parent_task']);
            $this->authorize('addSubtask', $parent, 'No puedes agregar subtareas a esa tarea. Las subtareas solo van bajo tareas raíz y requieren permiso para editarlas.');
            $project = $parent->project;
        } else {
            $project = $this->findProject($validated['project']);
            $this->authorize('create', [Task::class, $project], 'No tienes permiso para crear tareas en este proyecto.');
        }

        $task = $createTask->handle(
            $project,
            $this->user(),
            [
                'name' => trim($validated['name']),
                'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
                'status_id' => isset($validated['status']) ? $this->findStatus($project, $validated['status'])->id : null,
                'priority_id' => isset($validated['priority']) ? $this->findPriority($project, $validated['priority'])->id : null,
                'starts_on' => $validated['starts_on'] ?? null,
                'ends_on' => $validated['ends_on'] ?? null,
            ],
            $this->assigneeIds($project, $validated['assignees'] ?? []),
            $this->labelIds($project, $validated['labels'] ?? []),
            $parent,
        );

        return Response::json($this->taskSummary($task->refresh()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto. Obligatorio salvo que indiques parent_task.'),
            'parent_task' => $schema->string()->description('UUID de la tarea raíz bajo la que se crea una subtarea.'),
            'name' => $schema->string()->description('Nombre de la tarea.')->required(),
            ...TaskFields::schema($schema),
        ];
    }
}
