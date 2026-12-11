<?php

namespace App\Mcp\Tools;

use App\Enums\CommentThread;
use App\Models\Task;
use App\Models\TaskComment;
use App\Support\Mentions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Muestra el detalle de una tarea: descripción (Markdown), lista de verificación (checklist, con id de cada ítem), subtareas y los últimos comentarios internos. Úsala cuando ya tienes el UUID (de list-tasks o project-overview) y necesitas leer la tarea completa antes de editarla, comentarla o resumirla.')]
class GetTaskTool extends WorkbenchTool
{
    private const int COMMENTS = 20;

    public function handle(Request $request, Mentions $mentions): Response
    {
        $validated = $request->validate(['task' => ['required', 'string']]);

        $task = $this->findTask($validated['task']);

        $comments = $task->comments()
            ->where('thread', CommentThread::Internal->value)
            ->with('user')
            ->latest()
            ->limit(self::COMMENTS)
            ->get()
            ->reverse();

        $names = $mentions->names($comments->pluck('body'));

        return Response::json([
            ...$this->taskSummary($task),
            'description' => $task->description,
            'checklist' => UpdateTaskChecklistTool::checklistOf($task),
            'created_by' => $task->creator?->email,
            'subtasks' => $task->subtasks()->get()->map(fn (Task $subtask): array => $this->taskSummary($subtask))->all(),
            'comments' => $comments->map(fn (TaskComment $comment): array => [
                'author' => $comment->user?->name,
                'body' => $mentions->toPlain($comment->body, $names),
                'created_at' => $comment->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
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
