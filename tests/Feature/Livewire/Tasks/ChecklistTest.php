<?php

use App\Livewire\Tasks\Checklist;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use Livewire\Livewire;

it('adds, ticks, unticks, renames, reorders and removes checklist items', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $task = Task::factory()->for(Project::factory()->for($workspace))->create();

    $checklist = Livewire::actingAs($owner)
        ->test(Checklist::class, ['task' => $task])
        ->set('newItem', 'Revisar contrato')
        ->call('add')
        ->set('newItem', 'Enviar al cliente')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSet('newItem', '')
        ->assertDispatched('tasks-changed')
        ->assertSeeText('Revisar contrato')
        ->assertSee('data-checklist-progress="0/2"', false);

    [$first, $second] = $task->checklistItems()->get()->all();

    $checklist->call('toggle', $first->id)->assertSee('data-checklist-progress="1/2"', false);

    expect($first->fresh()->completed_at)->not->toBeNull()
        ->and($first->fresh()->completed_by_id)->toBe($owner->id);

    $checklist->call('toggle', $first->id);

    expect($first->fresh()->completed_at)->toBeNull()
        ->and($first->fresh()->completed_by_id)->toBeNull();

    $checklist->call('rename', $first->id, 'Revisar contrato firmado')
        ->call('reorder', $second->id, 0);

    expect($task->checklistItems()->pluck('body')->all())->toBe(['Enviar al cliente', 'Revisar contrato firmado']);

    $checklist->call('remove', $second->id);

    expect($task->checklistItems()->pluck('body')->all())->toBe(['Revisar contrato firmado']);
});

it('requires a text for a new item', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $task = Task::factory()->for(Project::factory()->for($workspace))->create();

    Livewire::actingAs($owner)
        ->test(Checklist::class, ['task' => $task])
        ->set('newItem', '')
        ->call('add')
        ->assertHasErrors(['newItem' => 'required']);
});

it('shows the checklist read-only to who cannot edit the task', function () {
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);
    $task = Task::factory()->for($project)->create();
    $item = TaskChecklistItem::factory()->for($task)->create(['body' => 'Paso ajeno']);

    Livewire::actingAs($member)
        ->test(Checklist::class, ['task' => $task])
        ->assertSeeText('Paso ajeno')
        ->assertDontSee('Agregar ítem…')
        ->call('toggle', $item->id)
        ->assertForbidden();

    expect($item->fresh()->completed_at)->toBeNull();
});
