<?php

use App\Enums\ProjectPriorityLevel;
use App\Enums\StatusCategory;
use App\Enums\TaskActivityEvent;
use App\Enums\WorkspaceRole;
use App\Livewire\Board\Index;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use Carbon\Carbon;
use Livewire\Livewire;

/**
 * A task of the project in the first status of a category.
 *
 * @param  array<string, mixed>  $attributes
 */
function boardTask(Project $project, array $attributes = [], StatusCategory $category = StatusCategory::Unstarted): Task
{
    return Task::factory()->for($project)->create([
        'status_id' => $project->statuses()->where('category', $category)->value('id'),
        ...$attributes,
    ]);
}

it('redirects guests to the login screen', function () {
    $this->get(route('board.index'))->assertRedirect(route('login'));
});

it('forbids a client user from opening the board', function () {
    [, $workspace] = superAdminWithWorkspace();
    $clientUser = User::factory()->memberOf($workspace, WorkspaceRole::Client)->create();

    $this->actingAs($clientUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSeeText('Pizarra');

    $this->actingAs($clientUser)
        ->get(route('board.index'))
        ->assertForbidden();
});

it('shows each person only the projects they can open', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    Project::factory()->for($workspace)->create(['name' => 'Portal propio']);
    $member = User::factory()->memberOf($workspace)->create();
    $assigned = Project::factory()->for($workspace)->create(['name' => 'Asignado']);
    Project::factory()->for($workspace)->create(['name' => 'Ajeno']);
    $assigned->members()->attach($member);

    $this->actingAs($owner)
        ->get(route('board.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSeeText('Portal propio')
        ->assertSeeText('Asignado')
        ->assertSeeText('Color del estado')
        ->assertSeeText('Sin tareas abiertas');

    Livewire::actingAs($member)
        ->test(Index::class)
        ->assertSeeText('Asignado')
        ->assertDontSeeText('Ajeno')
        ->assertDontSeeText('Portal propio');
});

it('shows a dated task on every day of its range and leaves undated tasks off', function () {
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create(['name' => 'Fechas']);

    $range = boardTask($project, ['name' => 'Rango lunes miércoles', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-25']);
    boardTask($project, ['name' => 'Solo inicio', 'starts_on' => '2026-11-26']);
    boardTask($project, ['name' => 'Solo término', 'ends_on' => '2026-11-27']);
    boardTask($project, ['name' => 'Semana pasada', 'starts_on' => '2026-11-16', 'ends_on' => '2026-11-20']);
    boardTask($project, ['name' => 'Sin fecha']);
    Task::factory()->subtaskOf($range)->create(['name' => 'Subtarea fechada', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-24']);
    boardTask($project, ['name' => 'Cerrada martes', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-24'], StatusCategory::Completed);

    $cells = Livewire::actingAs($owner)->test(Index::class)->instance()->rows->first()['cells'];
    $names = fn (string $day): array => array_map(fn (Task $task): string => $task->name, $cells[$day]['tasks']);

    expect($names('2026-11-23'))->toBe(['Rango lunes miércoles'])
        ->and($names('2026-11-24'))->toContain('Rango lunes miércoles', 'Subtarea fechada', 'Cerrada martes')
        ->and($names('2026-11-25'))->toBe(['Rango lunes miércoles'])
        ->and($names('2026-11-26'))->toBe(['Solo inicio'])
        ->and($names('2026-11-27'))->toBe(['Solo término']);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('data-task="Rango lunes miércoles"', false)
        ->assertSee('data-task="Subtarea fechada"', false)
        ->assertDontSee('data-task="Sin fecha"', false)
        ->assertDontSee('data-task="Semana pasada"', false);
});

it('paints tasks with their status and priority colors', function () {
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $status = $project->statuses()->where('category', StatusCategory::Started)->first();
    $priority = $project->priorities()->orderByDesc('position')->first();

    boardTask($project, [
        'name' => 'Con colores',
        'starts_on' => '2026-11-24',
        'ends_on' => '2026-11-24',
        'status_id' => $status->id,
        'priority_id' => $priority->id,
    ]);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('border-color: '.$status->color, false)
        ->assertSee('background-color: '.$priority->color, false)
        ->assertSee('data-status="'.$status->name.'"', false);
});

it('keeps the status color on the left edge only for closed tasks', function () {
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $status = $project->statuses()->where('category', StatusCategory::Completed)->first();

    boardTask($project, ['name' => 'Cerrada', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-24'], StatusCategory::Completed);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('border-left-color: '.$status->color, false)
        ->assertDontSee('style="border-color: '.$status->color, false);
});

it('offers the new task button on the projects of the user team', function () {
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);
    Project::factory()->for($workspace)->create();

    $board = Livewire::actingAs($member)->test(Index::class)->assertSee('task-panel-create', false);

    expect($board->instance()->creatableProjectIds)->toBe([$project->id => true]);
});

it('marks a project overdue only when its due date passed and it is not paused', function () {
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    [$owner, $workspace] = superAdminWithWorkspace();

    $overdue = Project::factory()->for($workspace)->create([
        'name' => 'Vence ayer',
        'due_on' => '2026-11-23',
        'priority' => ProjectPriorityLevel::Urgent,
    ]);
    $paused = Project::factory()->for($workspace)->paused()->create([
        'name' => 'Pausado vencido',
        'due_on' => '2026-11-20',
    ]);
    $current = Project::factory()->for($workspace)->create([
        'name' => 'Vence hoy',
        'due_on' => '2026-11-24',
    ]);

    $open = Task::factory()->for($overdue)->create([
        'name' => 'Tarea vencida',
        'ends_on' => '2026-11-22',
        'created_by_id' => $owner->id,
    ]);
    Task::factory()->for($overdue)->create([
        'name' => 'Tarea a tiempo',
        'ends_on' => '2026-11-24',
        'created_by_id' => $owner->id,
    ]);

    expect($overdue->isOverdue())->toBeTrue()
        ->and($paused->fresh()->isOverdue())->toBeFalse()
        ->and($current->isOverdue())->toBeFalse()
        ->and($open->fresh()->completed_at)->toBeNull();

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('data-project="Vence ayer" data-project-overdue="1"', false)
        ->assertSee('data-open-overdue="1"', false)
        ->assertSee('data-project="Pausado vencido" data-project-overdue="0"', false)
        ->assertSee('data-paused="1"', false)
        ->assertSee('data-project="Vence hoy" data-project-overdue="0"', false)
        ->set('onlyOverdue', true)
        ->assertSee('Vence ayer')
        ->assertDontSee('Vence hoy')
        ->set('onlyOverdue', false)
        ->set('hidePaused', true)
        ->assertDontSee('Pausado vencido')
        ->assertSee('Vence ayer');
});

it('flags projects without an open task today', function () {
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    [$owner, $workspace] = superAdminWithWorkspace();
    $busy = Project::factory()->for($workspace)->create(['name' => 'Con tarea hoy', 'due_on' => null]);
    $idle = Project::factory()->for($workspace)->create(['name' => 'Solo cerradas', 'due_on' => null]);
    Project::factory()->for($workspace)->paused()->create(['name' => 'En pausa hoy', 'due_on' => null]);

    boardTask($busy, ['name' => 'Abierta', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-25']);
    boardTask($idle, ['name' => 'Cerrada', 'ends_on' => '2026-11-24'], StatusCategory::Completed);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('data-date="2026-11-24" data-idle="0"', false)
        ->assertSee('data-date="2026-11-24" data-idle="1"', false)
        ->set('idleToday', true)
        ->assertSee('Solo cerradas')
        ->assertDontSee('Con tarea hoy')
        ->assertDontSee('En pausa hoy')
        ->set('idleToday', false)
        ->set('search', 'pausa')
        ->assertSee('En pausa hoy')
        ->assertDontSee('Con tarea hoy');
});

it('keeps the shared row order and a personal hide', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $first = Project::factory()->for($workspace)->create(['name' => 'Alfa']);
    $second = Project::factory()->for($workspace)->create(['name' => 'Beta']);
    $third = Project::factory()->for($workspace)->create(['name' => 'Gamma']);
    $member = User::factory()->memberOf($workspace)->create();
    $first->members()->attach($member);

    Livewire::actingAs($member)
        ->test(Index::class)
        ->call('reorderProjects', $first->id, 0)
        ->assertForbidden();

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->call('reorderProjects', $third->id, 0)
        ->assertSeeTextInOrder(['Gamma', 'Alfa', 'Beta']);

    expect($third->fresh()->board_position)->toBeLessThan($first->fresh()->board_position)
        ->and($first->fresh()->board_position)->toBeLessThan($second->fresh()->board_position);

    Livewire::actingAs($member)
        ->test(Index::class)
        ->call('hideProject', $first->uuid)
        ->assertDontSee('Alfa');

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('Alfa');

    Livewire::actingAs($member)
        ->test(Index::class)
        ->call('showProject', $first->uuid)
        ->assertSee('Alfa');
});

it('puts the week in the address and snaps to Monday', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    Project::factory()->for($workspace)->create(['name' => 'Semana visible']);

    Livewire::actingAs($owner)
        ->withQueryParams(['semana' => '2026-11-18'])
        ->test(Index::class)
        ->assertSet('week', '2026-11-16')
        ->call('currentWeek');
});

it('remembers the weekend toggle for the next visit', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    Project::factory()->for($workspace)->create(['name' => 'Semana visible']);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSet('weekend', false)
        ->set('weekend', true);

    expect($owner->fresh()->board_weekend)->toBeTrue();

    $this->actingAs($owner->fresh())
        ->get(route('board.index'))
        ->assertOk()
        ->assertSeeText('Sáb')
        ->assertSeeText('Dom');
});

it('opens the distraction-free view from the address and leaves it', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    Project::factory()->for($workspace)->create(['name' => 'En foco']);

    Livewire::actingAs($owner)
        ->withQueryParams(['enfoque' => 1])
        ->test(Index::class)
        ->assertSet('focus', true)
        ->assertSee('aria-label="Pizarra sin distracciones"', false)
        ->assertSeeText('En foco')
        ->assertDontSeeText('Buscar proyecto…')
        ->set('focus', false)
        ->assertDontSee('aria-label="Pizarra sin distracciones"', false)
        ->assertSeeText('Sin distracciones');
});

it('uses America/Santiago for today when UTC is already the next day', function () {
    $previous = date_default_timezone_get();
    config(['app.timezone' => 'America/Santiago']);
    date_default_timezone_set('America/Santiago');

    try {
        $this->travelTo(Carbon::parse('2026-11-23 02:30:00', 'UTC'));

        [$owner, $workspace] = superAdminWithWorkspace();
        $project = Project::factory()->for($workspace)->create([
            'name' => 'Reloj',
            'due_on' => '2026-11-21',
        ]);

        boardTask($project, ['name' => 'Ayer Santiago', 'ends_on' => '2026-11-21']);
        boardTask($project, ['name' => 'Hoy Santiago', 'ends_on' => '2026-11-22']);

        expect(today()->toDateString())->toBe('2026-11-22')
            ->and($project->isOverdue())->toBeTrue();

        Livewire::actingAs($owner)
            ->test(Index::class)
            ->assertSet('week', '2026-11-16')
            ->set('weekend', true)
            ->assertSee('data-task="Ayer Santiago" data-status="Por hacer" data-overdue="1"', false)
            ->assertSee('data-task="Hoy Santiago" data-status="Por hacer" data-overdue="0"', false);
    } finally {
        date_default_timezone_set($previous);
    }
});

it('shows the organization of each project that has one', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create(['name' => 'Sistema Ventas']);
    Project::factory()->for($workspace)->for($client)->create(['name' => 'Servicio API']);
    Project::factory()->for($workspace)->create(['name' => 'Proyecto suelto']);

    $html = Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSeeText('Proyecto suelto')
        ->assertSeeHtml('title="Organización: Sistema Ventas"')
        ->html();

    expect(substr_count($html, 'title="Organización: '))->toBe(1);
});

it('filters the board by organization and tolerates a cleared filter', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create(['name' => 'Sistema Ventas']);
    Project::factory()->for($workspace)->for($client)->create(['name' => 'Servicio API']);
    Project::factory()->for($workspace)->create(['name' => 'Proyecto suelto']);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSeeText('Proyecto suelto')
        ->set('clientIds', [$client->id])
        ->assertSeeText('Servicio API')
        ->assertDontSeeText('Proyecto suelto')
        ->set('clientIds', null)
        ->assertHasNoErrors()
        ->assertSeeText('Proyecto suelto');
});

it('changes the status of a task from the board and records it', function () {
    Carbon::setTestNow('2026-11-25 10:00');
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $task = boardTask($project, ['name' => 'Cambio rápido', 'starts_on' => '2026-11-25', 'ends_on' => '2026-11-25']);
    $done = $project->statuses()->where('category', StatusCategory::Completed)->sole();

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('data-status-menu="'.$task->uuid.'"', false)
        ->call('setTaskStatus', $task->uuid, $done->id)
        ->assertDispatched('tasks-changed')
        ->assertSee('data-task="Cambio rápido" data-status="'.$done->name.'"', false);

    $task->refresh();

    expect($task->status_id)->toBe($done->id)
        ->and($task->completed_at)->not->toBeNull()
        ->and($task->activities()->where('event', TaskActivityEvent::StatusChanged)->exists())->toBeTrue();
});

it('rejects a status of another project from the board', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $other = Project::factory()->for($workspace)->create();
    $task = boardTask($project);

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->call('setTaskStatus', $task->uuid, $other->statuses()->value('id'))
        ->assertNotFound();
});

it('does not let a member change the status of a task they are not assigned to', function () {
    Carbon::setTestNow('2026-11-25 10:00');
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);
    $task = boardTask($project, ['starts_on' => '2026-11-25']);
    $before = $task->status_id;

    Livewire::actingAs($member)
        ->test(Index::class)
        ->call('setTaskStatus', $task->uuid, $project->statuses()->where('category', StatusCategory::Completed)->value('id'));

    expect($task->fresh()->status_id)->toBe($before);
});

it('shows the checklist progress of a task', function () {
    Carbon::setTestNow('2026-11-25 10:00');
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $task = boardTask($project, ['starts_on' => '2026-11-25']);
    TaskChecklistItem::factory()->for($task)->done()->create();
    TaskChecklistItem::factory()->for($task)->count(2)->create();

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('data-checklist="1/3"', false);
});

it('ticks and adds checklist items from the board', function () {
    Carbon::setTestNow('2026-11-25 10:00');
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create();
    $task = boardTask($project, ['starts_on' => '2026-11-25']);
    $item = TaskChecklistItem::factory()->for($task)->create(['body' => 'Primero']);

    $board = Livewire::actingAs($owner)
        ->test(Index::class)
        ->assertSee('data-checklist-menu="'.$task->uuid.'"', false);

    expect($board->instance()->toggleChecklistItem($task->uuid, $item->id))
        ->toBe([['id' => $item->id, 'body' => 'Primero', 'done' => true]]);

    $list = $board->instance()->addChecklistItem($task->uuid, '  Segundo ');

    expect(array_column($list, 'body'))->toBe(['Primero', 'Segundo'])
        ->and($item->fresh()->completed_by_id)->toBe($owner->id);

    $board->call('toggleChecklistItem', $task->uuid, $item->id)
        ->assertSee('data-checklist="0/2"', false);
});

it('does not let a member tick the checklist of a task they are not assigned to', function () {
    Carbon::setTestNow('2026-11-25 10:00');
    [, $workspace] = superAdminWithWorkspace();
    $member = User::factory()->memberOf($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($member);
    $task = boardTask($project, ['starts_on' => '2026-11-25']);
    $item = TaskChecklistItem::factory()->for($task)->create();

    Livewire::actingAs($member)
        ->test(Index::class)
        ->call('toggleChecklistItem', $task->uuid, $item->id)
        ->call('addChecklistItem', $task->uuid, 'Intruso');

    expect($item->fresh()->completed_at)->toBeNull()
        ->and($task->checklistItems()->count())->toBe(1);
});
