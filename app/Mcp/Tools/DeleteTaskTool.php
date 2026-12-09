<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\DeleteTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
#[Description('Envía una tarea (con sus subtareas) a la papelera. Se puede restaurar desde la Papelera de Workbench. Úsala solo si te piden borrar o descartar la tarea; para cerrarla sin borrarla, usa update-task con un estado de categoría completed o cancelled.')]
class DeleteTaskTool extends WorkbenchTool
{
    public function handle(Request $request, DeleteTask $deleteTask): Response
    {
        $validated = $request->validate(['task' => ['required', 'string']], attributes: ['task' => 'tarea']);

        $task = $this->findTask($validated['task']);
        $this->authorize('delete', $task, 'No tienes permiso para eliminar esta tarea.');

        $deleteTask->handle($task, $this->user());

        return Response::text("La tarea «{$task->name}» quedó en la papelera.");
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('UUID de la tarea.')->required(),
        ];
    }
}
