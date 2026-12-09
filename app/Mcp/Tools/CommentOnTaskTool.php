<?php

namespace App\Mcp\Tools;

use App\Actions\Comments\PostComment;
use App\Enums\CommentThread;
use App\Livewire\Comments\Thread;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Publica un comentario en el hilo interno de una tarea (el cliente no lo ve). Úsala para dejar avances, preguntas o acuerdos sobre una tarea sin cambiar sus datos. Menciona con @Nombre a integrantes del equipo para notificarlos.')]
class CommentOnTaskTool extends WorkbenchTool
{
    public function handle(Request $request, PostComment $postComment): Response
    {
        $validated = $request->validate([
            'task' => ['required', 'string'],
            'body' => ['required', 'string', 'max:'.Thread::MAX_LENGTH],
        ], attributes: ['task' => 'tarea', 'body' => 'comentario']);

        $task = $this->findTask($validated['task']);
        $this->authorize(CommentThread::Internal->commentAbility(), $task, 'No tienes permiso para comentar esta tarea.');

        $postComment->handle($task, $this->user(), $validated['body'], thread: CommentThread::Internal);

        return Response::text("Comentario publicado en «{$task->name}».");
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('UUID de la tarea.')->required(),
            'body' => $schema->string()->description('Texto del comentario.')->required(),
        ];
    }
}
