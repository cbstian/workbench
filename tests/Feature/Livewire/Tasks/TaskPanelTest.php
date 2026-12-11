<?php

use App\Enums\StatusCategory;
use App\Livewire\Tasks\TaskPanel;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

it('creates a task from a board cell with that day as its dates', function () {
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);

    Livewire::actingAs($member)
        ->test(TaskPanel::class)
        ->dispatch('task-panel-create', project: $project->uuid, date: '2026-11-25')
        ->assertSet('show', true)
        ->assertSet('form.starts_on', '2026-11-25')
        ->assertSet('form.ends_on', '2026-11-25')
        ->assertSet('form.assignee_ids', [$member->id])
        ->set('form.name', 'Llamar al cliente')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('show', false)
        ->assertDispatched('tasks-changed');

    $task = Task::query()->where('name', 'Llamar al cliente')->sole();

    expect($task->project_id)->toBe($project->id)
        ->and($task->starts_on->toDateString())->toBe('2026-11-25')
        ->and($task->ends_on->toDateString())->toBe('2026-11-25')
        ->and($task->assignees->pluck('id')->all())->toBe([$member->id]);
});

it('assigns the creator by default and adds them to the team when they were not on it', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();

    expect($owner->isOnTeamOf($project))->toBeFalse();

    $panel = Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->call('create', $project->uuid)
        ->assertSet('form.assignee_ids', [$owner->id]);

    expect(collect($panel->instance()->assigneeOptions)->pluck('value')->all())->toContain($owner->id);

    $panel->set('form.name', 'Revisar poderes')
        ->call('save')
        ->assertHasNoErrors();

    $task = $project->tasks()->where('name', 'Revisar poderes')->sole();

    expect($task->assignees->pluck('id')->all())->toBe([$owner->id])
        ->and($owner->isOnTeamOf($project))->toBeTrue();
});

it('does not let anyone else outside the team be assigned', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $outsider = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->call('create', $project->uuid)
        ->set('form.name', 'Ajena')
        ->set('form.assignee_ids', [$owner->id, $outsider->id])
        ->call('save')
        ->assertHasErrors('form.assignee_ids.1');

    expect($outsider->isOnTeamOf($project))->toBeFalse();
});

it('rejects a project the user cannot create tasks in and ignores an invalid day', function () {
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $foreign = Project::factory()->for($workspace)->create();
    $own = Project::factory()->for($workspace)->create();
    $own->members()->attach($member);

    Livewire::actingAs($member)
        ->test(TaskPanel::class)
        ->call('create', $foreign->uuid)
        ->assertForbidden();

    Livewire::actingAs($member)
        ->test(TaskPanel::class)
        ->call('create', $own->uuid, null, '2026-02-30')
        ->assertSet('show', true)
        ->assertSet('form.starts_on', null);
});

it('edits, completes and trashes a task from the panel', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $task = Task::factory()->for($project)->create(['name' => 'Revisar', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-24']);

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->dispatch('task-panel-open', task: $task->uuid)
        ->assertSet('form.name', 'Revisar')
        ->set('form.name', 'Revisar contrato')
        ->set('form.ends_on', '2026-11-26')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('tasks-changed');

    expect($task->fresh()->name)->toBe('Revisar contrato')
        ->and($task->fresh()->ends_on->toDateString())->toBe('2026-11-26');

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->call('edit', $task->uuid)
        ->call('toggleCompleted')
        ->assertDispatched('tasks-changed');

    expect($task->fresh()->completed_at)->not->toBeNull()
        ->and($task->fresh()->status->category)->toBe(StatusCategory::Completed);

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->call('edit', $task->uuid)
        ->call('delete');

    expect($task->fresh()->trashed())->toBeTrue();
});

it('opens a task read-only for a teammate who may not edit it', function () {
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);
    $task = Task::factory()->for($project)->create(['name' => 'Ajena', 'ends_on' => '2026-11-24']);

    Livewire::actingAs($member)
        ->test(TaskPanel::class)
        ->call('edit', $task->uuid)
        ->assertSet('show', true)
        ->assertSee('Puedes ver esta tarea')
        ->set('form.name', 'Cambiada')
        ->call('save')
        ->assertForbidden();

    expect($task->fresh()->name)->toBe('Ajena');
});

it('saves the checklist written while creating a task', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();

    Livewire::actingAs($owner)
        ->test(TaskPanel::class)
        ->dispatch('task-panel-create', project: $project->uuid)
        ->assertSeeText('Lista de verificación')
        ->set('form.name', 'Preparar escritura')
        ->set('pendingChecklist', ['Pedir antecedentes', '  ', 'Revisar borrador'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('pendingChecklist', []);

    $task = $project->tasks()->where('name', 'Preparar escritura')->sole();

    expect($task->checklistItems()->pluck('body')->all())->toBe(['Pedir antecedentes', 'Revisar borrador']);
});
