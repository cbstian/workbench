<?php

namespace App\Mcp\Tools;

use App\Actions\Tasks\ManageTaskChecklist;
use App\Livewire\Tasks\Checklist;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Edita la lista de verificación (checklist) de una tarea en una sola llamada: agrega ítems (add), marca (check), desmarca (uncheck) o quita (remove) por id. Los ids vienen en checklist de get-task o de la respuesta de esta herramienta. Úsala para pasos pequeños dentro de una tarea; si un paso necesita responsable, fechas o estado propio, crea una subtarea con create-task.')]
class UpdateTaskChecklistTool extends WorkbenchTool
{
    public function handle(Request $request, ManageTaskChecklist $checklist): Response
    {
        $validated = $request->validate([
            'task' => ['required', 'string'],
            'add' => ['nullable', 'array', 'max:'.Checklist::MAX_ITEMS],
            'add.*' => ['required', 'string', 'max:255'],
            'check' => ['nullable', 'array'],
            'check.*' => ['integer'],
            'uncheck' => ['nullable', 'array'],
            'uncheck.*' => ['integer'],
            'remove' => ['nullable', 'array'],
            'remove.*' => ['integer'],
        ], attributes: ['task' => 'tarea', 'add.*' => 'ítem']);

        $task = $this->findTask($validated['task']);
        $this->authorize('update', $task, 'No tienes permiso para editar esta tarea.');

        $ids = [...($validated['check'] ?? []), ...($validated['uncheck'] ?? []), ...($validated['remove'] ?? [])];
        $items = $task->checklistItems()->whereKey($ids)->get()->keyBy('id');
        $unknown = array_values(array_diff(array_map('intval', $ids), $items->keys()->all()));

        if ($unknown !== []) {
            throw new ToolError('Estos ids no son ítems de la tarea: '.implode(', ', $unknown).'. Revisa checklist en get-task.');
        }

        $adding = array_values(array_filter(array_map('trim', $validated['add'] ?? []), fn (string $body): bool => $body !== ''));

        if ($task->checklistItems()->count() + count($adding) > Checklist::MAX_ITEMS) {
            throw new ToolError('La lista admite hasta '.Checklist::MAX_ITEMS.' ítems.');
        }

        DB::transaction(function () use ($task, $checklist, $validated, $items, $adding): void {
            foreach ($adding as $body) {
                $checklist->add($task, $body);
            }

            foreach ($validated['check'] ?? [] as $id) {
                $checklist->setDone($items[(int) $id], $this->user(), true);
            }

            foreach ($validated['uncheck'] ?? [] as $id) {
                $checklist->setDone($items[(int) $id], $this->user(), false);
            }

            foreach ($validated['remove'] ?? [] as $id) {
                $checklist->remove($items[(int) $id]);
            }
        });

        return Response::json([
            'task' => $task->uuid,
            'checklist' => self::checklistOf($task),
        ]);
    }

    /**
     * @return list<array{id: int, body: string, done: bool}>
     */
    public static function checklistOf(Task $task): array
    {
        return $task->checklistItems()->get()
            ->map(fn (TaskChecklistItem $item): array => ['id' => $item->id, 'body' => $item->body, 'done' => $item->isDone()])
            ->values()
            ->all();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('UUID de la tarea.')->required(),
            'add' => $schema->array()->items($schema->string())->description('Textos de ítems nuevos, en orden; quedan al final y sin marcar.'),
            'check' => $schema->array()->items($schema->integer())->description('Ids de ítems a marcar como hechos.'),
            'uncheck' => $schema->array()->items($schema->integer())->description('Ids de ítems a desmarcar.'),
            'remove' => $schema->array()->items($schema->integer())->description('Ids de ítems a quitar.'),
        ];
    }
}
