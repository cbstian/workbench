<?php

use App\Livewire\Projects\TaskRecurrences;
use App\Livewire\Tasks\RecurrencePanel;
use App\Livewire\Tasks\Show;
use App\Livewire\Tasks\TaskPanel;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRecurrence;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-07 08:00:00');
});

it('creates a task that repeats every week and counts it as the first occurrence', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->dispatch('task-panel-create', project: $project->uuid, date: '2026-12-07')
        ->set('form.name', 'Reporte semanal')
        ->set('recurrence.repeats', true)
        ->assertSet('recurrence.weekdays', [1])
        ->set('recurrence.weekdays', ['1', '4'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('show', false);

    $task = Task::query()->where('name', 'Reporte semanal')->sole();
    $series = $task->recurrence;

    expect($series)->not->toBeNull()
        ->and($series->weekdays)->toBe([1, 4])
        ->and($series->assignee_ids)->toBe([$owner->id])
        ->and($series->occurrences_count)->toBe(1)
        ->and($task->occurrence_on->toDateString())->toBe('2026-12-07')
        ->and($series->next_occurrence_on->toDateString())->toBe('2026-12-10');
});

it('asks for a date before repeating a task', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->call('create', $project->uuid)
        ->set('form.name', 'Sin fecha')
        ->set('recurrence.repeats', true)
        ->call('save')
        ->assertHasErrors('recurrence.repeats')
        ->assertSet('show', true);

    expect(Task::query()->where('name', 'Sin fecha')->exists())->toBeFalse();
});

it('turns an existing task into a monthly series from its page', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $task = Task::factory()->for($project)->create(['starts_on' => '2026-12-15', 'ends_on' => '2026-12-16']);
    Task::factory()->subtaskOf($task)->create(['name' => 'Firmar']);

    Livewire::actingAs($owner)
        ->test(Show::class, ['task' => $task])
        ->set('recurrence.repeats', true)
        ->set('recurrence.frequency', 'monthly')
        ->assertSet('recurrence.month_day', 15)
        ->call('save')
        ->assertHasNoErrors();

    $series = $task->refresh()->recurrence;

    expect($series->subtask_names)->toBe(['Firmar'])
        ->and($series->duration_days)->toBe(1)
        ->and($series->next_occurrence_on->toDateString())->toBe('2027-01-15');
});

it('edits, pauses and deletes a series from its panel', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $series = TaskRecurrence::factory()->for($project)->create(['name' => 'Antes', 'last_occurrence_on' => '2026-12-07', 'occurrences_count' => 1, 'next_occurrence_on' => '2026-12-08']);

    $panel = Livewire::actingAs($owner)
        ->test(RecurrencePanel::class)
        ->dispatch('recurrence-panel-open', recurrence: $series->uuid)
        ->assertSet('show', true)
        ->assertSet('form.name', 'Antes')
        ->set('form.name', 'Después')
        ->set('subtasks', "Paso uno\n\nPaso dos")
        ->set('recurrence.interval', 2)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('recurrences-changed');

    $series->refresh();

    expect($series->name)->toBe('Después')
        ->and($series->subtask_names)->toBe(['Paso uno', 'Paso dos'])
        ->and($series->next_occurrence_on->toDateString())->toBe('2026-12-09');

    $panel->dispatch('recurrence-panel-open', recurrence: $series->uuid)->call('togglePaused');
    expect($series->refresh()->isPaused())->toBeTrue();

    $panel->dispatch('recurrence-panel-open', recurrence: $series->uuid)->call('delete');
    expect($series->refresh()->trashed())->toBeTrue();
});

it('lets a member change only the series they created', function () {
    [, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $member = User::factory()->memberOf($workspace)->create();
    $project->members()->attach($member);
    $own = TaskRecurrence::factory()->for($project)->create(['created_by_id' => $member->id]);
    $other = TaskRecurrence::factory()->for($project)->create();

    expect($member->can('update', $own))->toBeTrue()
        ->and($member->can('update', $other))->toBeFalse();

    Livewire::actingAs($member)
        ->test(RecurrencePanel::class)
        ->call('edit', $other->uuid)
        ->assertForbidden();
});

it('lists the series of a project in its settings', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    TaskRecurrence::factory()->for($project)->weekly([1, 4])->create(['name' => 'Reporte semanal']);

    Livewire::actingAs($owner)
        ->test(TaskRecurrences::class, ['project' => $project])
        ->assertSeeText('Reporte semanal')
        ->assertSeeText('Cada semana los lunes y jueves');
});
