<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds, ticks, renames, removes and reorders the checklist items of a task.
 * Used by the task panel, the task page and the MCP server.
 *
 * Authorization is the caller's job (TaskPolicy::update).
 */
class ManageTaskChecklist
{
    private const int GAP = 1024;

    public function add(Task $task, string $body): TaskChecklistItem
    {
        $position = ((int) $task->checklistItems()->max('position')) + self::GAP;

        return $task->checklistItems()->create([
            'body' => trim($body),
            'position' => $position,
        ]);
    }

    public function setDone(TaskChecklistItem $item, User $actor, bool $done): void
    {
        $item->update([
            'completed_at' => $done ? ($item->completed_at ?? now()) : null,
            'completed_by_id' => $done ? ($item->completed_by_id ?? $actor->id) : null,
        ]);
    }

    public function rename(TaskChecklistItem $item, string $body): void
    {
        $item->update(['body' => trim($body)]);
    }

    public function remove(TaskChecklistItem $item): void
    {
        $item->delete();
    }

    /**
     * Place $item at $position (0-based) among the task's other items.
     */
    public function move(TaskChecklistItem $item, int $position): void
    {
        DB::transaction(function () use ($item, $position): void {
            $ids = TaskChecklistItem::query()
                ->where('task_id', $item->task_id)
                ->whereKeyNot($item->id)
                ->orderBy('position')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            array_splice($ids, max(0, min($position, count($ids))), 0, [$item->id]);

            foreach ($ids as $index => $id) {
                TaskChecklistItem::query()->whereKey($id)->update(['position' => ($index + 1) * self::GAP]);
            }
        });
    }
}
