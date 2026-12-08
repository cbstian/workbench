<?php

use App\Actions\Tasks\SaveTaskRecurrence;
use App\Enums\TaskActivityEvent;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRecurrence;
use App\Models\User;

beforeEach(function () {
    $this->travelTo('2026-12-07 08:00:00');
});

/**
 * @return array{project: Project, owner: User, member: User}
 */
function recurringProject(): array
{
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $member = User::factory()->memberOf($workspace)->create();
    $project->members()->attach($member);

    return compact('project', 'owner', 'member');
}

it('creates the task of the day with the template of the series', function () {
    ['project' => $project, 'member' => $member] = recurringProject();
    $label = $project->taskLabels()->create(['name' => 'SII']);
    $priority = $project->priorities()->where('is_initial', false)->first();

    $series = TaskRecurrence::factory()->for($project)->weekly([1])->create([
        'name' => 'Declaración semanal',
        'description' => 'Revisar el formulario.',
        'priority_id' => $priority->id,
        'assignee_ids' => [$member->id],
        'label_ids' => [$label->id],
        'subtask_names' => ['Descargar libro', 'Enviar'],
        'duration_days' => 2,
        'starts_on' => '2026-12-07',
        'next_occurrence_on' => '2026-12-07',
    ]);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    $task = Task::query()->where('recurrence_id', $series->id)->sole();

    expect($task->name)->toBe('Declaración semanal')
        ->and($task->description)->toBe('Revisar el formulario.')
        ->and($task->priority_id)->toBe($priority->id)
        ->and($task->starts_on->toDateString())->toBe('2026-12-07')
        ->and($task->ends_on->toDateString())->toBe('2026-12-09')
        ->and($task->occurrence_on->toDateString())->toBe('2026-12-07')
        ->and($task->assignees->pluck('id')->all())->toBe([$member->id])
        ->and($task->labels->pluck('id')->all())->toBe([$label->id])
        ->and($task->subtasks->pluck('name')->all())->toBe(['Descargar libro', 'Enviar'])
        ->and($task->activities()->where('event', TaskActivityEvent::RecurrenceGenerated)->exists())->toBeTrue();

    $series->refresh();

    expect($series->occurrences_count)->toBe(1)
        ->and($series->next_occurrence_on->toDateString())->toBe('2026-12-14');
});

it('does not create the same occurrence twice', function () {
    ['project' => $project] = recurringProject();
    $series = TaskRecurrence::factory()->for($project)->weekly([1])->create(['starts_on' => '2026-12-07', 'next_occurrence_on' => '2026-12-07']);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();
    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    expect($series->tasks()->count())->toBe(1);
});

it('catches up on the days the scheduler missed', function () {
    ['project' => $project] = recurringProject();
    $series = TaskRecurrence::factory()->for($project)->create(['starts_on' => '2026-12-04', 'next_occurrence_on' => '2026-12-04']);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    expect($series->tasks()->orderBy('occurrence_on')->pluck('occurrence_on')->map->toDateString()->all())
        ->toBe(['2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07'])
        ->and($series->refresh()->next_occurrence_on->toDateString())->toBe('2026-12-08');
});

it('creates tasks the days in advance the series asks for', function () {
    ['project' => $project] = recurringProject();
    $series = TaskRecurrence::factory()->for($project)->weekly([3])->create([
        'starts_on' => '2026-12-09',
        'next_occurrence_on' => '2026-12-09',
        'lead_days' => 2,
    ]);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();
    expect($series->tasks()->count())->toBe(1);

    $this->travelTo('2026-12-08 08:00:00');
    $this->artisan('tasks:generate-recurring')->assertSuccessful();
    expect($series->tasks()->count())->toBe(1);
});

it('skips paused and trashed series and moves past paused projects without tasks', function () {
    ['project' => $project] = recurringProject();
    $paused = TaskRecurrence::factory()->for($project)->paused()->create();
    $trashed = TaskRecurrence::factory()->for($project)->create();
    $trashed->delete();

    $pausedProject = Project::factory()->for($project->workspace)->paused()->create();
    $onPausedProject = TaskRecurrence::factory()->for($pausedProject)->create();

    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    expect(Task::query()->whereNotNull('recurrence_id')->count())->toBe(0)
        ->and($paused->refresh()->next_occurrence_on->toDateString())->toBe('2026-12-07')
        ->and($onPausedProject->refresh()->next_occurrence_on->toDateString())->toBe('2026-12-08');
});

it('leaves out assignees who left the team', function () {
    ['project' => $project, 'member' => $member, 'owner' => $owner] = recurringProject();
    $series = TaskRecurrence::factory()->for($project)->create(['assignee_ids' => [$member->id, $owner->id]]);
    $project->members()->detach($member);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    expect($series->tasks()->sole()->assignees)->toBeEmpty();
});

it('ends after the number of occurrences of the series', function () {
    ['project' => $project] = recurringProject();
    $series = TaskRecurrence::factory()->for($project)->create([
        'starts_on' => '2026-12-05',
        'next_occurrence_on' => '2026-12-05',
        'max_occurrences' => 2,
    ]);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    expect($series->tasks()->count())->toBe(2)
        ->and($series->refresh()->isFinished())->toBeTrue();
});

it('changes only the occurrences still to come when the series is edited', function () {
    ['project' => $project, 'owner' => $owner] = recurringProject();
    $series = TaskRecurrence::factory()->for($project)->create(['name' => 'Antes']);

    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    app(SaveTaskRecurrence::class)->handle($project, $owner, [
        'name' => 'Después',
        'description' => null,
        'status_id' => $series->status_id,
        'priority_id' => $series->priority_id,
        'assignee_ids' => [],
        'label_ids' => [],
        'subtask_names' => [],
        'duration_days' => 0,
    ], [
        'frequency' => 'weekly',
        'interval' => 1,
        'weekdays' => [5],
        'monthly_mode' => null,
        'month_day' => null,
        'week_of_month' => null,
        'weekday' => null,
        'starts_on' => '2026-12-07',
        'until_on' => null,
        'max_occurrences' => null,
        'lead_days' => 0,
    ], $series);

    expect($series->tasks()->sole()->name)->toBe('Antes')
        ->and($series->refresh()->next_occurrence_on->toDateString())->toBe('2026-12-11');

    $this->travelTo('2026-12-11 08:00:00');
    $this->artisan('tasks:generate-recurring')->assertSuccessful();

    expect($series->tasks()->orderBy('occurrence_on')->pluck('name')->all())->toBe(['Antes', 'Después']);
});
