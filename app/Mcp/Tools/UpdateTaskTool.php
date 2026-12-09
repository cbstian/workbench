<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\UpdateTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Edita una tarea: nombre, descripción, estado, prioridad, responsables, etiquetas o fechas. Úsala también para completar, reabrir, reasignar o reprogramar. Solo cambian los campos que envíes: para vaciar descripción o fechas envía null. assignees y labels reemplazan la lista completa cuando se envían. Para completar una tarea, cambia su estado a uno de categoría "completed".')]
class UpdateTaskTool extends WorkbenchTool
{
    public function handle(Request $request, UpdateTask $updateTask): Response
    {
        $validated = $request->validate([
            ...TaskFields::rules(),
            'task' => ['required', 'string'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ], TaskFields::messages(), TaskFields::attributes());

        $task = $this->findTask($validated['task']);
        $this->authorize('update', $task, 'No tienes permiso para editar esta tarea.');

        $project = $task->project;
        $sent = fn (string $key): bool => array_key_exists($key, $request->all());

        $startsOn = $sent('starts_on') ? ($validated['starts_on'] ?? null) : $task->starts_on?->toDateString();
        $endsOn = $sent('ends_on') ? ($validated['ends_on'] ?? null) : $task->ends_on?->toDateString();

        if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
            throw new ToolError('La fecha de término no puede ser anterior a la de inicio.');
        }

        $updateTask->handle(
            $task,
            $this->user(),
            [
                'name' => isset($validated['name']) ? trim($validated['name']) : $task->name,
                'description' => $sent('description') ? (filled($validated['description'] ?? null) ? $validated['description'] : null) : $task->description,
                'status_id' => isset($validated['status']) ? $this->findStatus($project, $validated['status'])->id : $task->status_id,
                'priority_id' => isset($validated['priority']) ? $this->findPriority($project, $validated['priority'])->id : $task->priority_id,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ],
            isset($validated['assignees'])
                ? $this->assigneeIds($project, $validated['assignees'])
                : $task->assignees()->pluck('users.id')->map(fn ($id): int => (int) $id)->all(),
            isset($validated['labels'])
                ? $this->labelIds($project, $validated['labels'])
                : $task->labels()->pluck('task_labels.id')->map(fn ($id): int => (int) $id)->all(),
        );

        return Response::json($this->taskSummary($task->refresh()));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('UUID de la tarea.')->required(),
            'name' => $schema->string()->description('Nuevo nombre.'),
            ...TaskFields::schema($schema),
        ];
    }
}
