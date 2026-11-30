<?php

use App\Enums\StatusCategory;
use App\Livewire\Board\TaskModal;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

it('creates a task from a board cell with that day as its dates', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);

    Livewire::actingAs($member)
        ->test(TaskModal::class)
        ->dispatch('board-task-create', project: $project->uuid, date: '2026-11-25')
        ->assertSet('open', true)
        ->assertSet('form.starts_on', '2026-11-25')
        ->assertSet('form.ends_on', '2026-11-25')
        ->assertSet('form.assignee_ids', [$member->id])
        ->set('form.name', 'Llamar al cliente')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('open', false)
        ->assertDispatched('board-tasks-changed');

    $task = Task::query()->where('name', 'Llamar al cliente')->sole();

    expect($task->project_id)->toBe($project->id)
        ->and($task->starts_on->toDateString())->toBe('2026-11-25')
        ->and($task->ends_on->toDateString())->toBe('2026-11-25')
        ->and($task->assignees->pluck('id')->all())->toBe([$member->id]);
});

it('rejects a cell of a project the user cannot open or an invalid day', function () {
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $foreign = Project::factory()->for($workspace)->create();
    $own = Project::factory()->for($workspace)->create();
    $own->members()->attach($member);

    Livewire::actingAs($member)
        ->test(TaskModal::class)
        ->call('create', $foreign->uuid, '2026-11-25')
        ->assertNotFound();

    Livewire::actingAs($member)
        ->test(TaskModal::class)
        ->call('create', $own->uuid, '2026-02-30')
        ->assertStatus(422);
});

it('edits, completes and trashes a task from the modal', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $task = Task::factory()->for($project)->create(['name' => 'Revisar', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-24']);

    Livewire::actingAs($owner)
        ->test(TaskModal::class)
        ->dispatch('board-task-open', task: $task->uuid)
        ->assertSet('form.name', 'Revisar')
        ->set('form.name', 'Revisar contrato')
        ->set('form.ends_on', '2026-11-26')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('board-tasks-changed');

    expect($task->fresh()->name)->toBe('Revisar contrato')
        ->and($task->fresh()->ends_on->toDateString())->toBe('2026-11-26');

    Livewire::actingAs($owner)
        ->test(TaskModal::class)
        ->call('edit', $task->uuid)
        ->call('toggleCompleted')
        ->assertDispatched('board-tasks-changed');

    expect($task->fresh()->completed_at)->not->toBeNull()
        ->and($task->fresh()->status->category)->toBe(StatusCategory::Completed);

    Livewire::actingAs($owner)
        ->test(TaskModal::class)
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
        ->test(TaskModal::class)
        ->call('edit', $task->uuid)
        ->assertSet('open', true)
        ->assertSee('Puedes ver esta tarea')
        ->set('form.name', 'Cambiada')
        ->call('save')
        ->assertForbidden();

    expect($task->fresh()->name)->toBe('Ajena');
});
