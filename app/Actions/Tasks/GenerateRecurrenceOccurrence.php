<?php

namespace App\Actions\Tasks;

use App\Enums\TaskActivityEvent;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskRecurrence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Creates the task of the next occurrence of a series and moves the series on.
 *
 * The task copies the series template through CreateTask (position, history
 * and project initial values included): assignees who left the team, labels
 * sent to the trash and a deleted status or priority are left out, the last
 * two replaced by the project's initial values. A paused project gets no task
 * but the series still moves on, so its dates are not piled up.
 */
class GenerateRecurrenceOccurrence
{
    public function __construct(private CreateTask $createTask) {}

    /**
     * Returns the created task, or null when nothing was created: the series
     * changed meanwhile, ended, or its project is paused.
     */
    public function handle(TaskRecurrence $recurrence): ?Task
    {
        return DB::transaction(function () use ($recurrence): ?Task {
            $recurrence = TaskRecurrence::query()->whereKey($recurrence->id)->lockForUpdate()->first();

            if ($recurrence === null || $recurrence->isPaused() || $recurrence->next_occurrence_on === null) {
                return null;
            }

            $on = CarbonImmutable::parse($recurrence->next_occurrence_on->format('Y-m-d'));
            $project = $recurrence->project;
            $task = null;

            if ($project !== null && ! $project->isPaused() && ! $recurrence->tasks()->withTrashed()->where('occurrence_on', $on->toDateString())->exists()) {
                $task = $this->createTask($recurrence, $on);
            }

            $recurrence->occurrences_count++;
            $recurrence->last_occurrence_on = $on;
            $recurrence->next_occurrence_on = $recurrence->max_occurrences !== null && $recurrence->occurrences_count >= $recurrence->max_occurrences
                ? null
                : $recurrence->schedule()->nextAfter($on);
            $recurrence->save();

            return $task;
        });
    }

    private function createTask(TaskRecurrence $recurrence, CarbonImmutable $on): Task
    {
        $project = $recurrence->project;
        $actor = User::withTrashed()->findOrFail($recurrence->created_by_id);

        $assigneeIds = $project->members()
            ->whereIn('users.id', $recurrence->assignee_ids ?? [])
            ->pluck('users.id')->map(fn ($id): int => (int) $id)->values()->all();

        $labelIds = $project->taskLabels()
            ->whereIn('id', $recurrence->label_ids ?? [])
            ->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $task = $this->createTask->handle($project, $actor, [
            'name' => $recurrence->name,
            'description' => $recurrence->description,
            'status_id' => $project->statuses()->whereKey($recurrence->status_id)->value('id'),
            'priority_id' => $project->priorities()->whereKey($recurrence->priority_id)->value('id'),
            'starts_on' => $on->toDateString(),
            'ends_on' => $on->addDays($recurrence->duration_days)->toDateString(),
        ], $assigneeIds, $labelIds);

        $task->forceFill(['recurrence_id' => $recurrence->id, 'occurrence_on' => $on->toDateString()])->save();

        foreach ($recurrence->subtask_names ?? [] as $name) {
            $this->createTask->handle($project, $actor, ['name' => $name], parent: $task);
        }

        TaskActivity::record($task, null, TaskActivityEvent::RecurrenceGenerated, metadata: [
            'recurrence_id' => $recurrence->id,
            'rule' => $recurrence->schedule()->describe($recurrence->max_occurrences),
        ]);

        return $task;
    }
}
