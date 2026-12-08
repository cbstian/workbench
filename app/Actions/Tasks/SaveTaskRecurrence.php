<?php

namespace App\Actions\Tasks;

use App\Enums\TaskActivityEvent;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskRecurrence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates or changes a recurring task series.
 *
 * A new series may start from an existing root task, which becomes its first
 * occurrence. Changing a series never touches the tasks already created: the
 * next occurrence is recalculated from the later of the last occurrence and
 * today, so the new rule applies only from now on.
 */
class SaveTaskRecurrence
{
    /**
     * @param  array{name: string, description: string|null, status_id: int, priority_id: int, assignee_ids: list<int>, label_ids: list<int>, subtask_names: list<string>, duration_days: int}  $template
     * @param  array{frequency: string, interval: int, weekdays: list<int>, monthly_mode: string|null, month_day: int|null, week_of_month: int|null, weekday: int|null, starts_on: string, until_on: string|null, max_occurrences: int|null, lead_days: int}  $rule
     */
    public function handle(Project $project, User $actor, array $template, array $rule, ?TaskRecurrence $recurrence = null, ?Task $firstOccurrence = null): TaskRecurrence
    {
        if ($firstOccurrence !== null && ($firstOccurrence->parent_id !== null || $firstOccurrence->project_id !== $project->id || $firstOccurrence->recurrence_id !== null)) {
            throw new InvalidArgumentException('Only a root task of the same project outside any series can start a series.');
        }

        return DB::transaction(function () use ($project, $actor, $template, $rule, $recurrence, $firstOccurrence): TaskRecurrence {
            $isNew = $recurrence === null;
            $recurrence ??= new TaskRecurrence(['project_id' => $project->id, 'created_by_id' => $actor->id]);

            $recurrence->fill([...$template, ...$rule]);

            if ($firstOccurrence !== null) {
                $recurrence->last_occurrence_on = $rule['starts_on'];
                $recurrence->occurrences_count = 1;
            }

            $recurrence->next_occurrence_on = $this->nextOccurrence($recurrence);
            $recurrence->save();

            if ($firstOccurrence !== null) {
                $firstOccurrence->forceFill(['recurrence_id' => $recurrence->id, 'occurrence_on' => $rule['starts_on']])->save();
            }

            $this->record($recurrence, $actor, $isNew ? 'created' : 'updated', $firstOccurrence);

            return $recurrence;
        });
    }

    /**
     * Template of a series that starts from $task: its data, its assignees,
     * its labels, the names of its subtasks and how many days it lasts. A closed
     * status is replaced by the project's initial one, so new tasks start open.
     *
     * @return array{name: string, description: string|null, status_id: int, priority_id: int, assignee_ids: list<int>, label_ids: list<int>, subtask_names: list<string>, duration_days: int}
     */
    public static function templateFromTask(Task $task): array
    {
        $duration = $task->starts_on !== null && $task->ends_on !== null
            ? (int) $task->starts_on->diffInDays($task->ends_on)
            : 0;

        return [
            'name' => $task->name,
            'description' => $task->description,
            'status_id' => $task->status?->category->isClosed()
                ? (int) $task->project->initialStatus()->value('id')
                : $task->status_id,
            'priority_id' => $task->priority_id,
            'assignee_ids' => $task->assignees()->pluck('users.id')->map(fn ($id): int => (int) $id)->values()->all(),
            'label_ids' => $task->labels()->pluck('task_labels.id')->map(fn ($id): int => (int) $id)->values()->all(),
            'subtask_names' => $task->subtasks()->pluck('name')->values()->all(),
            'duration_days' => max(0, min(365, $duration)),
        ];
    }

    public function pause(TaskRecurrence $recurrence, User $actor): void
    {
        $recurrence->forceFill(['paused_at' => now()])->save();
        $this->record($recurrence, $actor, 'paused');
    }

    /**
     * Resume a paused series from today on: the dates missed while paused are skipped.
     */
    public function resume(TaskRecurrence $recurrence, User $actor): void
    {
        $recurrence->paused_at = null;
        $recurrence->next_occurrence_on = $this->nextOccurrence($recurrence);
        $recurrence->save();
        $this->record($recurrence, $actor, 'resumed');
    }

    /**
     * Send the series to the trash. Tasks it created stay as they are.
     */
    public function delete(TaskRecurrence $recurrence, User $actor): void
    {
        DB::transaction(function () use ($recurrence, $actor): void {
            $this->record($recurrence, $actor, 'deleted');
            $recurrence->delete();
        });
    }

    /**
     * Next date to create: after the last occurrence and not before today,
     * or null once the cap on occurrences is reached or the series ended.
     */
    public function nextOccurrence(TaskRecurrence $recurrence): ?CarbonImmutable
    {
        if ($recurrence->max_occurrences !== null && $recurrence->occurrences_count >= $recurrence->max_occurrences) {
            return null;
        }

        $from = CarbonImmutable::today();

        if ($recurrence->last_occurrence_on !== null) {
            $afterLast = CarbonImmutable::parse($recurrence->last_occurrence_on->format('Y-m-d'))->addDay();
            $from = $afterLast->greaterThan($from) ? $afterLast : $from;
        }

        return $recurrence->schedule()->firstOnOrAfter($from);
    }

    /**
     * Note the change in the history of the task that started the series or
     * of its latest occurrence.
     */
    private function record(TaskRecurrence $recurrence, User $actor, string $action, ?Task $task = null): void
    {
        $task ??= $recurrence->tasks()->latest('occurrence_on')->first();

        if ($task === null) {
            return;
        }

        TaskActivity::record($task, $actor, TaskActivityEvent::RecurrenceChanged, metadata: [
            'action' => $action,
            'recurrence_id' => $recurrence->id,
            'rule' => $recurrence->schedule()->describe($recurrence->max_occurrences),
        ]);
    }
}
