<?php

use App\Enums\ProjectPriorityLevel;
use App\Enums\StatusCategory;
use App\Enums\TaskActivityEvent;
use App\Enums\WorkspaceRole;
use App\Mcp\McpContext;
use App\Mcp\Servers\WorkbenchServer;
use App\Mcp\Tools\AddProjectMemberTool;
use App\Mcp\Tools\CommentOnTaskTool;
use App\Mcp\Tools\CreateLabelTool;
use App\Mcp\Tools\CreateProjectStatusTool;
use App\Mcp\Tools\CreateProjectTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\CreateWikiPageTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\GetWikiPageTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ListWikiPagesTool;
use App\Mcp\Tools\ProjectOverviewTool;
use App\Mcp\Tools\UpdateProjectTool;
use App\Mcp\Tools\UpdateTaskChecklistTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\TaskComment;
use App\Models\TaskRecurrence;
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

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class, ['detail' => 'full'])
        ->assertOk()
        ->assertSee('Sitio web')
        ->assertSee('mario@example.com')
        ->assertDontSee('Proyecto ajeno');
});

it('lists projects in one line each unless the full detail is asked for', function () {
    ['workspace' => $workspace, 'admin' => $admin] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee(['Sitio web', '"state":'])
        ->assertDontSee(['mario@example.com', '"statuses":', '"labels":']);

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class, ['detail' => 'otro'])
        ->assertHasErrors();
});

it('lets the super admin reach every project of the workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();

    mcpAs($owner, $workspace)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee(['Sitio web', 'Proyecto ajeno']);
});

it('reports the project state, task progress and, to the super admin, the organizations and workspace wiki', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'admin' => $admin, 'project' => $project, 'otherProject' => $otherProject] = mcpWorkspace();
    $client = Client::factory()->for($workspace)->create(['name' => 'Andes']);
    $project->update(['due_on' => null]);
    $otherProject->update(['due_on' => null]);
    Task::factory()->for($project)->create(['status_id' => $project->statuses()->where('category', StatusCategory::Completed)->value('id')]);
    Task::factory()->for($project)->create(['starts_on' => null, 'ends_on' => null]);

    mcpAs($owner, $workspace)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee([
            '"can_use_workspace_wiki":true',
            '"organizations":[{"uuid":"'.$client->uuid.'","name":"Andes","can_use_wiki":true}]',
            '"state":"active"',
            '"tasks":{"total":2,"closed":1,"overdue":0}',
            '"state":"empty"',
        ]);

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee(['"can_use_workspace_wiki":false', '"organizations":[]']);
});

it('shows the recurrence of a recurring task', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $recurrence = TaskRecurrence::factory()->for($project)->paused()->create();
    $task = Task::factory()->for($project)->create(['recurrence_id' => $recurrence->id, 'occurrence_on' => today()]);
    $single = Task::factory()->for($project)->create();

    mcpAs($admin, $workspace)->tool(GetTaskTool::class, ['task' => $task->uuid])
        ->assertOk()
        ->assertSee(['"recurrence":{"schedule":"', '"paused":true', '"next_occurrence_on":"'.today()->toDateString().'"']);

    mcpAs($admin, $workspace)->tool(GetTaskTool::class, ['task' => $single->uuid])
        ->assertSee('"recurrence":null');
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

it('lists tasks in one line each unless the full detail is asked for', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $project->taskLabels()->create(['name' => 'Urgente-cliente']);
    Task::factory()->for($project)->create(['name' => 'Con etiqueta'])->labels()->attach($project->taskLabels()->sole());

    mcpAs($admin, $workspace)->tool(ListTasksTool::class)
        ->assertOk()
        ->assertSee(['Con etiqueta', '"project":"Sitio web"'])
        ->assertDontSee(['Urgente-cliente', '"url":']);

    mcpAs($admin, $workspace)->tool(ListTasksTool::class, ['detail' => 'full'])
        ->assertOk()
        ->assertSee(['Urgente-cliente', '"url":']);
});

it('gives the overview of a project in one call', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'member' => $member, 'project' => $project, 'otherProject' => $otherProject] = mcpWorkspace();
    $started = $project->statuses()->where('name', 'En curso')->value('id');
    $overdue = Task::factory()->for($project)->create(['name' => 'Vencida', 'ends_on' => today()->subDays(3)]);
    $overdue->assignees()->attach($member, ['assigned_by_id' => $admin->id]);
    Task::factory()->for($project)->create(['name' => 'Por vencer', 'ends_on' => today()->addDays(5), 'status_id' => $started]);
    Task::factory()->for($project)->create(['name' => 'Lejana', 'ends_on' => today()->addDays(60)]);
    Task::factory()->for($project)->create(['name' => 'Cerrada vencida', 'ends_on' => today()->subDay(), 'status_id' => $project->statuses()->where('name', 'Hecho')->value('id')]);
    Task::factory()->for($otherProject)->create(['name' => 'De otro proyecto', 'ends_on' => today()->subDay()]);
    TaskComment::factory()->for($overdue)->for($admin)->create(['body' => 'Falta la aprobación']);

    $response = mcpAs($admin, $workspace)->tool(ProjectOverviewTool::class, ['project' => $project->uuid])
        ->assertOk()
        ->assertSee([
            '"team":[',
            'mario@example.com',
            '{"status":"Backlog","category":"backlog","count":2}',
            '{"status":"En curso","category":"started","count":1}',
            '"unassigned_open_tasks":2',
            '"overdue":{"total":1,"tasks":[{"uuid":"'.$overdue->uuid.'","name":"Vencida"',
            '"until":"'.today()->addDays(14)->toDateString().'","total":1',
            '"in_progress":{"total":1,"tasks":[{"uuid":',
            'Falta la aprobación',
        ])
        ->assertDontSee(['Cerrada vencida', 'De otro proyecto', '"Hecho","category":"completed","count"']);

    mcpAs($admin, $workspace)->tool(ProjectOverviewTool::class, ['project' => $project->uuid, 'upcoming_days' => 90])
        ->assertSee('"total":2,"tasks":[{"uuid"');
});

it('does not give the overview of a project outside the team', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'otherProject' => $otherProject] = mcpWorkspace();
    Task::factory()->for($otherProject)->create(['name' => 'Secreta']);

    mcpAs($admin, $workspace)->tool(ProjectOverviewTool::class, ['project' => $otherProject->uuid])
        ->assertHasErrors()
        ->assertDontSee('Secreta');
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

it('registers the project, label, status and team tools', function () {
    $tools = collect((new ReflectionProperty(WorkbenchServer::class, 'tools'))->getDefaultValue())
        ->map(fn (string $tool): string => class_basename($tool));

    expect($tools->all())->toContain(
        'CreateProjectTool',
        'UpdateProjectTool',
        'CreateLabelTool',
        'CreateProjectStatusTool',
        'AddProjectMemberTool',
        'ProjectOverviewTool',
    );
});

it('creates a project in the connection workspace with the default workflow', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();
    $other = Workspace::factory()->for($workspace->account)->create();

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, ['name' => 'Portal nuevo'])
        ->assertOk()
        ->assertSee(['Portal nuevo', 'Backlog', 'ninguna']);

    $project = Project::query()->where('name', 'Portal nuevo')->sole();

    expect($project->workspace_id)->toBe($workspace->id)
        ->and($project->created_by_id)->toBe($owner->id)
        ->and($project->icon)->toBe('📁')
        ->and($project->priority)->toBe(ProjectPriorityLevel::None)
        ->and($project->isPaused())->toBeFalse()
        ->and($project->client_id)->toBeNull()
        ->and($project->statuses()->pluck('name')->all())->toBe(['Backlog', 'Por hacer', 'En curso', 'Hecho', 'Cancelado'])
        ->and($project->initialStatus->name)->toBe('Backlog')
        ->and($project->priorities()->count())->toBe(5)
        ->and($project->taskLabels()->count())->toBe(0)
        ->and($project->members()->pluck('users.id')->all())->toBe([]);

    mcpAs($owner, $other)->tool(ListProjectsTool::class)->assertOk()->assertDontSee('Portal nuevo');
});

it('creates a project with client, team, priority, due date and pause', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'member' => $member] = mcpWorkspace();
    $client = Client::factory()->for($workspace)->create(['name' => 'Acme']);
    Client::factory()->create(['name' => 'Acme']);

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, [
        'name' => 'Campaña',
        'description' => 'Importada',
        'client' => 'acme',
        'priority' => 'Alta',
        'due_on' => '2026-12-31',
        'paused' => true,
        'is_visible_to_client' => true,
        'team' => ['MARIO@example.com'],
    ])->assertOk();

    $project = $workspace->projects()->where('name', 'Campaña')->sole();

    expect($project->description)->toBe('Importada')
        ->and($project->client_id)->toBe($client->id)
        ->and($project->priority)->toBe(ProjectPriorityLevel::High)
        ->and($project->due_on->toDateString())->toBe('2026-12-31')
        ->and($project->isPaused())->toBeTrue()
        ->and($project->paused_by_id)->toBe($owner->id)
        ->and($project->is_visible_to_client)->toBeTrue()
        ->and($project->members()->pluck('users.id')->all())->toBe([$member->id]);
});

it('rejects an invalid project and does not store it', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, [])
        ->assertHasErrors(['El campo nombre es obligatorio.']);

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, ['name' => 'Fechas', 'due_on' => '31-12-2026'])
        ->assertHasErrors(['La fecha de término debe tener el formato AAAA-MM-DD.']);

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, ['name' => 'Prioridad', 'priority' => 'crítica'])
        ->assertHasErrors(['La prioridad «crítica» no es válida.']);

    expect(Project::query()->whereIn('name', ['Fechas', 'Prioridad'])->exists())->toBeFalse();
});

it('forbids an admin from creating a project', function () {
    ['workspace' => $workspace, 'admin' => $admin] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(CreateProjectTool::class, ['name' => 'Intruso'])
        ->assertHasErrors(['No tienes permiso para crear proyectos. Solo el Super admin del espacio puede crearlos.']);

    expect(Project::query()->where('name', 'Intruso')->exists())->toBeFalse();
});

it('does not create a project with a client or teammate from another workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();
    Client::factory()->create(['name' => 'Ajeno']);
    $outsider = User::factory()->memberOf(Workspace::factory()->create())->create(['email' => 'fuera@example.com']);
    $clientUser = User::factory()->memberOf($workspace, WorkspaceRole::Client)->create(['email' => 'cliente@example.com']);

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, ['name' => 'Con ajeno', 'client' => 'Ajeno'])
        ->assertHasErrors(['No encontré la organización (client) «Ajeno»']);

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, ['name' => 'Con ajeno', 'team' => [$outsider->email]])
        ->assertHasErrors(['no es admin ni miembro de este espacio']);

    mcpAs($owner, $workspace)->tool(CreateProjectTool::class, ['name' => 'Con ajeno', 'team' => [$clientUser->email]])
        ->assertHasErrors(['no es admin ni miembro de este espacio']);

    expect(Project::query()->where('name', 'Con ajeno')->exists())->toBeFalse();
});

it('updates only the project fields that were sent', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $project->update(['description' => 'Se mantiene', 'due_on' => '2026-12-20', 'priority' => ProjectPriorityLevel::Low]);

    mcpAs($admin, $workspace)->tool(UpdateProjectTool::class, [
        'project' => $project->uuid,
        'name' => 'Renombrado',
        'due_on' => null,
        'paused' => true,
        'priority' => 'urgent',
    ])->assertOk()->assertSee('Renombrado');

    $project->refresh();

    expect($project->name)->toBe('Renombrado')
        ->and($project->description)->toBe('Se mantiene')
        ->and($project->due_on)->toBeNull()
        ->and($project->priority)->toBe(ProjectPriorityLevel::Urgent)
        ->and($project->isPaused())->toBeTrue()
        ->and($project->paused_by_id)->toBe($admin->id);
});

it('rejects an invalid project update', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'project' => $project] = mcpWorkspace();
    $project->update(['due_on' => '2026-08-01']);

    mcpAs($owner, $workspace)->tool(UpdateProjectTool::class, [
        'project' => $project->uuid,
        'due_on' => 'mañana',
    ])->assertHasErrors(['La fecha de término debe tener el formato AAAA-MM-DD.']);

    expect($project->fresh()->due_on->toDateString())->toBe('2026-08-01');
});

it('forbids a member from editing a project', function () {
    ['workspace' => $workspace, 'member' => $member, 'project' => $project] = mcpWorkspace();

    mcpAs($member, $workspace)->tool(UpdateProjectTool::class, [
        'project' => $project->uuid,
        'name' => 'Tomado',
    ])->assertHasErrors(['No tienes permiso para editar este proyecto.']);

    expect($project->fresh()->name)->toBe('Sitio web');
});

it('does not edit a project from another workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();
    $foreign = Project::factory()->create(['name' => 'De otro espacio']);

    mcpAs($owner, $workspace)->tool(UpdateProjectTool::class, [
        'project' => $foreign->uuid,
        'name' => 'Tomado',
    ])->assertHasErrors();

    expect($foreign->fresh()->name)->toBe('De otro espacio');
});

it('creates a label and lists it with the project', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(CreateLabelTool::class, [
        'project' => $project->uuid,
        'name' => ' Importación ',
        'color' => '#AA00CC',
    ])->assertOk()->assertSee('Importación');

    $label = $project->taskLabels()->sole();

    expect($label->name)->toBe('Importación')
        ->and($label->color)->toBe('#aa00cc');

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class, ['detail' => 'full'])
        ->assertOk()
        ->assertSee('Importación');
});

it('rejects an invalid or duplicate label', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $project->taskLabels()->create(['name' => 'Bug']);

    mcpAs($admin, $workspace)->tool(CreateLabelTool::class, ['project' => $project->uuid])
        ->assertHasErrors(['El campo nombre es obligatorio.']);

    mcpAs($admin, $workspace)->tool(CreateLabelTool::class, [
        'project' => $project->uuid,
        'name' => 'Roja',
        'color' => 'red',
    ])->assertHasErrors(['El color debe tener el formato #RRGGBB.']);

    mcpAs($admin, $workspace)->tool(CreateLabelTool::class, [
        'project' => $project->uuid,
        'name' => 'bug',
    ])->assertHasErrors(['Ya existe una etiqueta con ese nombre en este proyecto.']);

    expect($project->taskLabels()->pluck('name')->all())->toBe(['Bug']);
});

it('forbids a member from creating labels', function () {
    ['workspace' => $workspace, 'member' => $member, 'project' => $project] = mcpWorkspace();

    mcpAs($member, $workspace)->tool(CreateLabelTool::class, [
        'project' => $project->uuid,
        'name' => 'Secreta',
    ])->assertHasErrors(['No tienes permiso para configurar etiquetas de este proyecto.']);

    expect($project->taskLabels()->where('name', 'Secreta')->exists())->toBeFalse();
});

it('does not create a label on a project from another workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();
    $foreign = Project::factory()->create();

    mcpAs($owner, $workspace)->tool(CreateLabelTool::class, [
        'project' => $foreign->uuid,
        'name' => 'Intrusa',
    ])->assertHasErrors();

    expect($foreign->taskLabels()->where('name', 'Intrusa')->exists())->toBeFalse();
});

it('creates a project status with its category', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(CreateProjectStatusTool::class, [
        'project' => $project->uuid,
        'name' => 'Revisión',
        'category' => 'en curso',
        'color' => '#AA00CC',
    ])->assertOk()->assertSee('Revisión');

    $status = $project->statuses()->where('name', 'Revisión')->sole();

    expect($status->category)->toBe(StatusCategory::Started)
        ->and($status->color)->toBe('#aa00cc')
        ->and($status->is_initial)->toBeFalse()
        ->and($status->position)->toBe(6144);

    mcpAs($admin, $workspace)->tool(ListProjectsTool::class, ['detail' => 'full'])->assertOk()->assertSee('Revisión');
});

it('rejects an invalid or duplicate project status', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();

    mcpAs($admin, $workspace)->tool(CreateProjectStatusTool::class, [
        'project' => $project->uuid,
        'name' => 'Sin categoría',
    ])->assertHasErrors(['El campo categoría es obligatorio.']);

    mcpAs($admin, $workspace)->tool(CreateProjectStatusTool::class, [
        'project' => $project->uuid,
        'name' => 'Raro',
        'category' => 'inventada',
    ])->assertHasErrors(['La categoría «inventada» no es válida.']);

    mcpAs($admin, $workspace)->tool(CreateProjectStatusTool::class, [
        'project' => $project->uuid,
        'name' => 'backlog',
        'category' => 'backlog',
    ])->assertHasErrors(['Ya existe un estado con ese nombre en este proyecto.']);

    expect($project->statuses()->where('name', 'Raro')->exists())->toBeFalse();
});

it('forbids a member from creating project statuses', function () {
    ['workspace' => $workspace, 'member' => $member, 'project' => $project] = mcpWorkspace();

    mcpAs($member, $workspace)->tool(CreateProjectStatusTool::class, [
        'project' => $project->uuid,
        'name' => 'Oculto',
        'category' => 'started',
    ])->assertHasErrors(['No tienes permiso para configurar estados de este proyecto.']);

    expect($project->statuses()->where('name', 'Oculto')->exists())->toBeFalse();
});

it('does not create a status on a project from another workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner] = mcpWorkspace();
    $foreign = Project::factory()->create();

    mcpAs($owner, $workspace)->tool(CreateProjectStatusTool::class, [
        'project' => $foreign->uuid,
        'name' => 'Ajeno',
        'category' => 'started',
    ])->assertHasErrors();

    expect($foreign->statuses()->where('name', 'Ajeno')->exists())->toBeFalse();
});

it('adds an existing workspace member to the project team', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'project' => $project] = mcpWorkspace();
    $extra = User::factory()->memberOf($workspace)->create(['name' => 'Lía', 'email' => 'lia@example.com']);

    mcpAs($owner, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $project->uuid,
        'email' => 'LIA@example.com',
    ])->assertOk()->assertSee('lia@example.com');

    expect($extra->isOnTeamOf($project))->toBeTrue();

    $this->assertDatabaseHas('project_user', [
        'project_id' => $project->id,
        'user_id' => $extra->id,
        'created_by_id' => $owner->id,
    ]);
});

it('rejects an invalid project member', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'project' => $project] = mcpWorkspace();
    $clientUser = User::factory()->memberOf($workspace, WorkspaceRole::Client)->create(['email' => 'cliente@example.com']);

    mcpAs($owner, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $project->uuid,
        'email' => 'no-es-email',
    ])->assertHasErrors(['correo válido']);

    mcpAs($owner, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $project->uuid,
        'email' => $clientUser->email,
    ])->assertHasErrors(['no es admin ni miembro de este espacio']);

    mcpAs($owner, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $project->uuid,
        'email' => 'mario@example.com',
    ])->assertHasErrors(['ya es integrante del equipo de este proyecto']);

    expect($clientUser->isOnTeamOf($project))->toBeFalse();
});

it('forbids an admin from adding project members', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $extra = User::factory()->memberOf($workspace)->create(['email' => 'lia@example.com']);

    mcpAs($admin, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $project->uuid,
        'email' => $extra->email,
    ])->assertHasErrors(['No tienes permiso para modificar el equipo de este proyecto.']);

    expect($extra->isOnTeamOf($project))->toBeFalse();
});

it('does not add a member to a project from another workspace', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'project' => $project] = mcpWorkspace();
    $foreignWorkspace = Workspace::factory()->create();
    $foreign = Project::factory()->for($foreignWorkspace)->create();
    $outsider = User::factory()->memberOf($foreignWorkspace)->create(['email' => 'fuera@example.com']);
    $local = User::factory()->memberOf($workspace)->create(['email' => 'local@example.com']);

    mcpAs($owner, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $foreign->uuid,
        'email' => $local->email,
    ])->assertHasErrors();

    mcpAs($owner, $workspace)->tool(AddProjectMemberTool::class, [
        'project' => $project->uuid,
        'email' => $outsider->email,
    ])->assertHasErrors(['no es admin ni miembro de este espacio']);

    expect($local->isOnTeamOf($foreign))->toBeFalse()
        ->and($outsider->isOnTeamOf($project))->toBeFalse();
});

it('reads and edits the checklist of a task', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = mcpWorkspace();
    $task = Task::factory()->for($project)->create();
    $existing = TaskChecklistItem::factory()->for($task)->create(['body' => 'Paso previo']);
    $removed = TaskChecklistItem::factory()->for($task)->create(['body' => 'Paso sobrante', 'position' => 2048]);

    mcpAs($admin, $workspace)->tool(GetTaskTool::class, ['task' => $task->uuid])
        ->assertOk()
        ->assertSee('Paso previo');

    mcpAs($admin, $workspace)->tool(UpdateTaskChecklistTool::class, [
        'task' => $task->uuid,
        'add' => ['Redactar borrador', 'Enviar'],
        'check' => [$existing->id],
        'remove' => [$removed->id],
    ])->assertOk()->assertSee('Redactar borrador');

    expect($task->checklistItems()->pluck('body')->all())->toBe(['Paso previo', 'Redactar borrador', 'Enviar'])
        ->and($existing->fresh()->completed_by_id)->toBe($admin->id);

    mcpAs($admin, $workspace)->tool(UpdateTaskChecklistTool::class, ['task' => $task->uuid, 'uncheck' => [$existing->id]])->assertOk();

    expect($existing->fresh()->completed_at)->toBeNull();
});

it('refuses checklist items of another task or a task the user cannot edit', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'member' => $member, 'project' => $project] = mcpWorkspace();
    $task = Task::factory()->for($project)->create();
    $foreign = TaskChecklistItem::factory()->for(Task::factory()->for($project))->create();

    mcpAs($admin, $workspace)->tool(UpdateTaskChecklistTool::class, ['task' => $task->uuid, 'check' => [$foreign->id]])
        ->assertHasErrors();

    mcpAs($member, $workspace)->tool(UpdateTaskChecklistTool::class, ['task' => $task->uuid, 'add' => ['Intruso']])
        ->assertHasErrors();

    expect($task->checklistItems()->count())->toBe(0)
        ->and($foreign->fresh()->completed_at)->toBeNull();
});
