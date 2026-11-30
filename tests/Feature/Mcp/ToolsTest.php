<?php

use App\Enums\TaskActivityEvent;
use App\Enums\WorkspaceRole;
use App\Mcp\McpContext;
use App\Mcp\Servers\WorkbenchServer;
use App\Mcp\Tools\CommentOnTaskTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\CreateWikiPageTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\GetWikiPageTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ListWikiPagesTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Models\Page;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Mcp\Server\Testing\PendingTestResponse;

/**
 * A workspace with an admin on the team of one project but not of another.
 *
 * @return array{owner: User, workspace: Workspace, admin: User, member: User, project: Project, otherProject: Project}
 */
function mcpWorkspace(): array
{
    [$owner, $workspace] = superAdminWithWorkspace();
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create(['name' => 'Ana Admin', 'email' => 'ana@example.com']);
    $member = User::factory()->memberOf($workspace)->create(['name' => 'Mario Miembro', 'email' => 'mario@example.com']);
    $project = Project::factory()->for($workspace)->create(['name' => 'Sitio web']);
    $otherProject = Project::factory()->for($workspace)->create(['name' => 'Proyecto ajeno']);
    $project->members()->attach([$admin->id, $member->id]);

    return compact('owner', 'workspace', 'admin', 'member', 'project', 'otherProject');
}

/**
 * The MCP server acting as the user, on the workspace of their connection.
 */
function mcpAs(User $user, Workspace $workspace): WorkbenchServer|PendingTestResponse
{
    app()->instance(McpContext::class, new McpContext($user, $workspace));

    return WorkbenchServer::actingAs($user);
}

it('lists only the projects the admin works on', function () {
    ['workspace' => $workspace, 'admin' => $admin] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee('Sitio web')
        ->assertSee('mario@example.com')
        ->assertDontSee('Proyecto ajeno');
});

it('lets the super admin reach every project of the workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();

    mcpAs($owner, $workspace)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee(['Sitio web', 'Proyecto ajeno']);
});

it('creates a task with names for status, priority and labels and emails for assignees', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $project->taskLabels()->create(['name' => 'Bug']);

    mcpAs($admin, $workspace)->tool(CreateTaskTool::class, [
        'project' => $project->uuid,
        'name' => 'Preparar propuesta',
        'status' => 'en curso',
        'priority' => 'Alta',
        'labels' => ['bug'],
        'assignees' => ['MARIO@example.com'],
        'ends_on' => '2026-12-10',
    ])->assertOk()->assertSee('Preparar propuesta');

    $task = Task::query()->where('name', 'Preparar propuesta')->sole();

    expect($task->status->name)->toBe('En curso')
        ->and($task->priority->name)->toBe('alta')
        ->and($task->labels->pluck('name')->all())->toBe(['Bug'])
        ->and($task->assignees->pluck('email')->all())->toBe(['mario@example.com'])
        ->and($task->created_by_id)->toBe($admin->id)
        ->and($task->activities()->where('event', TaskActivityEvent::Created)->exists())->toBeTrue();
});

it('explains which names are valid when a status does not exist', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(CreateTaskTool::class, [
        'project' => $project->uuid,
        'name' => 'Tarea',
        'status' => 'Inventado',
    ])->assertHasErrors(['El proyecto no tiene el estado «Inventado». Estados disponibles: Backlog, Por hacer, En curso, Hecho, Cancelado.']);

    expect(Task::query()->count())->toBe(0);
});

it('does not let an admin touch tasks of a project outside their team', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'otherProject' => $otherProject] = mcpWorkspace();
    $task = Task::factory()->for($otherProject)->create();

    mcpAs($admin, $workspace)->tool(CreateTaskTool::class, ['project' => $otherProject->uuid, 'name' => 'Intruso'])->assertHasErrors();
    mcpAs($admin, $workspace)->tool(DeleteTaskTool::class, ['task' => $task->uuid])->assertHasErrors();

    expect($task->fresh()->trashed())->toBeFalse()
        ->and(Task::query()->where('name', 'Intruso')->exists())->toBeFalse();
});

it('does not reach tasks of another workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();
    $foreignTask = Task::factory()->create(['name' => 'Tarea de otro espacio']);

    mcpAs($owner, $workspace)->tool(GetTaskTool::class, ['task' => $foreignTask->uuid])->assertHasErrors();
    mcpAs($owner, $workspace)->tool(ListTasksTool::class)->assertOk()->assertDontSee('Tarea de otro espacio');
});

it('creates subtasks only under root tasks', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $root = Task::factory()->for($project)->create();
    $subtask = Task::factory()->subtaskOf($root)->create();

    mcpAs($admin, $workspace)->tool(CreateTaskTool::class, ['parent_task' => $root->uuid, 'name' => 'Hija'])->assertOk();
    mcpAs($admin, $workspace)->tool(CreateTaskTool::class, ['parent_task' => $subtask->uuid, 'name' => 'Nieta'])->assertHasErrors();

    expect($root->subtasks()->pluck('name')->all())->toContain('Hija')
        ->and(Task::query()->where('name', 'Nieta')->exists())->toBeFalse();
});

it('updates only the fields sent', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'member' => $member, 'project' => $project] = mcpWorkspace();
    $task = Task::factory()->for($project)->create(['name' => 'Original', 'description' => 'Se mantiene', 'starts_on' => '2026-12-01']);
    $task->assignees()->attach($member, ['assigned_by_id' => $admin->id]);

    mcpAs($admin, $workspace)->tool(UpdateTaskTool::class, [
        'task' => $task->uuid,
        'status' => 'Hecho',
        'starts_on' => null,
    ])->assertOk();

    $task->refresh();

    expect($task->name)->toBe('Original')
        ->and($task->description)->toBe('Se mantiene')
        ->and($task->starts_on)->toBeNull()
        ->and($task->status->name)->toBe('Hecho')
        ->and($task->completed_at)->not->toBeNull()
        ->and($task->assignees->pluck('id')->all())->toBe([$member->id]);
});

it('rejects an end date before the stored start date', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $task = Task::factory()->for($project)->create(['starts_on' => '2026-12-10']);

    mcpAs($admin, $workspace)->tool(UpdateTaskTool::class, ['task' => $task->uuid, 'ends_on' => '2026-12-01'])
        ->assertHasErrors(['La fecha de término no puede ser anterior a la de inicio.']);
});

it('lists open tasks and filters by assignee', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'member' => $member, 'project' => $project] = mcpWorkspace();
    Task::factory()->for($project)->create(['name' => 'Abierta de Mario'])->assignees()->attach($member, ['assigned_by_id' => $admin->id]);
    Task::factory()->for($project)->create(['name' => 'Abierta sin asignar']);
    Task::factory()->for($project)->create(['name' => 'Ya cerrada', 'status_id' => $project->statuses()->where('name', 'Hecho')->value('id')]);

    mcpAs($admin, $workspace)->tool(ListTasksTool::class)
        ->assertOk()
        ->assertSee(['Abierta de Mario', 'Abierta sin asignar'])
        ->assertDontSee('Ya cerrada');

    mcpAs($admin, $workspace)->tool(ListTasksTool::class, ['assignee' => 'mario@example.com'])
        ->assertSee('Abierta de Mario')
        ->assertDontSee('Abierta sin asignar');
});

it('comments on the internal thread and shows the comment in the task', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $task = Task::factory()->for($project)->create();

    mcpAs($admin, $workspace)->tool(CommentOnTaskTool::class, ['task' => $task->uuid, 'body' => 'Revisado por el agente'])->assertOk();

    mcpAs($admin, $workspace)->tool(GetTaskTool::class, ['task' => $task->uuid])
        ->assertOk()
        ->assertSee('Revisado por el agente');
});

it('sends a task to the trash recording who deleted it', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $task = Task::factory()->for($project)->create();

    mcpAs($admin, $workspace)->tool(DeleteTaskTool::class, ['task' => $task->uuid])->assertOk();

    $task = Task::withTrashed()->find($task->id);

    expect($task->trashed())->toBeTrue()
        ->and($task->deleted_by_id)->toBe($admin->id);
});

it('creates a project wiki page with its body, also as a subpage', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $parent = Page::factory()->forProject($project)->create(['title' => 'Manual']);

    mcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, [
        'parent_page' => $parent->uuid,
        'title' => 'Instalación',
        'body' => '# Pasos',
    ])->assertOk();

    $page = Page::query()->where('title', 'Instalación')->sole();

    expect($page->project_id)->toBe($project->id)
        ->and($page->parent_id)->toBe($parent->id)
        ->and($page->body)->toBe('# Pasos');

    mcpAs($admin, $workspace)->tool(ListWikiPagesTool::class, ['project' => $project->uuid])->assertSee(['Manual', 'Instalación']);
    mcpAs($admin, $workspace)->tool(GetWikiPageTool::class, ['page' => $page->uuid])->assertSee('# Pasos');
});

it('keeps the workspace wiki for the super admin', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'owner' => $owner] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, ['title' => 'Política interna'])
        ->assertHasErrors(['La wiki del espacio de trabajo solo está disponible para el Super admin. Indica un proyecto.']);

    mcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['title' => 'Política interna'])->assertOk();

    expect(Page::query()->where('title', 'Política interna')->sole()->project_id)->toBeNull();
});

it('offers no tool to create or edit projects', function () {
    $tools = collect((new ReflectionProperty(WorkbenchServer::class, 'tools'))->getDefaultValue());

    expect($tools->filter(fn (string $tool): bool => str_contains(class_basename($tool), 'Project') && ! str_starts_with(class_basename($tool), 'List')))->toBeEmpty();
});
