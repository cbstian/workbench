<?php

use App\Enums\PageActivityEvent;
use App\Enums\WorkspaceRole;
use App\Mcp\McpContext;
use App\Mcp\Servers\WorkbenchServer;
use App\Mcp\Tools\CreateWikiPageTool;
use App\Mcp\Tools\GetWikiPageTool;
use App\Mcp\Tools\ListWikiPagesTool;
use App\Mcp\Tools\UpdateWikiPageTool;
use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ClientPortal;
use Laravel\Mcp\Server\Testing\PendingTestResponse;

/**
 * A workspace with a client «Andes Café» (and «Río Azul»), a project of that
 * client visible to it with an admin on its team, another project the admin
 * is not on, and a client user of Andes Café.
 *
 * @return array{owner: User, workspace: Workspace, admin: User, client: Client, otherClient: Client, clientUser: User, project: Project, otherProject: Project}
 */
function wikiVisibilitySetup(): array
{
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create(['name' => 'Andes Café']);
    $otherClient = Client::factory()->for($workspace)->create(['name' => 'Río Azul']);
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create(['email' => 'ana@example.com']);
    $project = Project::factory()->for($workspace)->create(['name' => 'Sitio web', 'client_id' => $client->id, 'is_visible_to_client' => true]);
    $otherProject = Project::factory()->for($workspace)->create(['name' => 'Proyecto ajeno']);
    $project->members()->attach($admin);

    $clientUser = User::factory()->memberOf($workspace, WorkspaceRole::Client)->create();
    $clientUser->clients()->withPivotValue('workspace_id', $workspace->id)->attach($client);

    return compact('owner', 'workspace', 'admin', 'client', 'otherClient', 'clientUser', 'project', 'otherProject');
}

function wikiMcpAs(User $user, Workspace $workspace): WorkbenchServer|PendingTestResponse
{
    app()->instance(McpContext::class, new McpContext($user, $workspace));

    return WorkbenchServer::actingAs($user);
}

it('creates a project page hidden by default, or visible to the client when asked', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project, 'clientUser' => $clientUser] = wikiVisibilitySetup();

    wikiMcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, ['project' => $project->uuid, 'title' => 'Interna'])
        ->assertOk()
        ->assertSee('"is_visible_to_client":false');

    wikiMcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, ['project' => $project->uuid, 'title' => 'Manual', 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee(['"is_visible_to_client":true', '"effectively_visible":true', '"visibility_warnings":[]']);

    $manual = Page::query()->where('title', 'Manual')->sole();

    expect(Page::query()->where('title', 'Interna')->sole()->is_visible_to_client)->toBeFalse()
        ->and($manual->is_visible_to_client)->toBeTrue()
        ->and(app(ClientPortal::class)->canSeePage($clientUser, $manual))->toBeTrue();
});

it('warns when a visible page sits under a hidden parent, and the client does not see it', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project, 'clientUser' => $clientUser] = wikiVisibilitySetup();
    $parent = Page::factory()->forProject($project)->create(['title' => 'Borradores']);

    wikiMcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, ['parent_page' => $parent->uuid, 'title' => 'Guía', 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee(['"effectively_visible":false', 'su página padre «Borradores»']);

    $page = Page::query()->where('title', 'Guía')->sole();

    expect(app(ClientPortal::class)->canSeePage($clientUser, $page))->toBeFalse();

    wikiMcpAs($admin, $workspace)->tool(ListWikiPagesTool::class, ['project' => $project->uuid])
        ->assertSee('"title":"Guía","icon":null,"parent_page":"'.$parent->uuid.'","is_visible_to_client":true,"effectively_visible":false');

    wikiMcpAs($admin, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $parent->uuid, 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee('"effectively_visible":true');

    expect(app(ClientPortal::class)->canSeePage($clientUser, $page->fresh()))->toBeTrue();

    wikiMcpAs($admin, $workspace)->tool(GetWikiPageTool::class, ['page' => $page->uuid])
        ->assertSee(['"is_visible_to_client":true', '"effectively_visible":true', '"visibility_warnings":[]']);
});

it('warns when the project itself is not shown to the client', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'otherProject' => $otherProject] = wikiVisibilitySetup();

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['project' => $otherProject->uuid, 'title' => 'Plan', 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee(['"effectively_visible":false', 'no tiene cliente']);
});

it('updates only the fields sent and records the history like the editor', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'project' => $project] = wikiVisibilitySetup();
    $page = Page::factory()->forProject($project)->create(['title' => 'Manual', 'icon' => '📘', 'body' => 'Original']);

    wikiMcpAs($admin, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $page->uuid, 'title' => 'Manual v2', 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee(['Manual v2', '"is_visible_to_client":true']);

    $page->refresh();

    expect($page->title)->toBe('Manual v2')
        ->and($page->icon)->toBe('📘')
        ->and($page->body)->toBe('Original')
        ->and($page->is_visible_to_client)->toBeTrue()
        ->and($page->updated_by_id)->toBe($admin->id)
        ->and($page->activities()->where('event', PageActivityEvent::Updated)->exists())->toBeTrue();

    wikiMcpAs($admin, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $page->uuid, 'body' => '# Nuevo', 'icon' => null])->assertOk();

    $page->refresh();

    expect($page->body)->toBe('# Nuevo')
        ->and($page->icon)->toBeNull()
        ->and($page->title)->toBe('Manual v2')
        ->and($page->is_visible_to_client)->toBeTrue()
        ->and($page->activities()->where('event', PageActivityEvent::BodyUpdated)->exists())->toBeTrue();
});

it('shares a workspace-wiki page with clients by name or uuid and reports them', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'client' => $client, 'otherClient' => $otherClient, 'clientUser' => $clientUser] = wikiVisibilitySetup();

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['title' => 'Tarifas', 'shared_with_clients' => ['andes café', $otherClient->uuid]])
        ->assertOk()
        ->assertSee(['"is_visible_to_client":true', '"name":"Andes Café"', '"name":"Río Azul"', '"effectively_visible":true']);

    $page = Page::query()->where('title', 'Tarifas')->sole();

    expect($page->clients()->pluck('name')->sort()->values()->all())->toBe(['Andes Café', 'Río Azul'])
        ->and(app(ClientPortal::class)->canSeePage($clientUser, $page))->toBeTrue();

    wikiMcpAs($owner, $workspace)->tool(ListWikiPagesTool::class)
        ->assertSee('"shared_with_clients":["Andes Café","Río Azul"],"effectively_visible":true');

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $page->uuid, 'shared_with_clients' => [$otherClient->name]])
        ->assertOk();

    expect($page->clients()->pluck('name')->all())->toBe(['Río Azul'])
        ->and(app(ClientPortal::class)->canSeePage($clientUser, $page->fresh()))->toBeFalse();

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $page->uuid, 'is_visible_to_client' => false])
        ->assertOk()
        ->assertSee(['"is_visible_to_client":false', '"shared_with_clients":[]']);

    expect($page->fresh()->is_visible_to_client)->toBeFalse()
        ->and($page->clients()->count())->toBe(0);
});

it('warns when a parent of a workspace page is not shared with the same client', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'client' => $client, 'otherClient' => $otherClient] = wikiVisibilitySetup();
    $parent = Page::factory()->sharedWith($otherClient)->create(['workspace_id' => $workspace->id, 'title' => 'Comercial']);

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['parent_page' => $parent->uuid, 'title' => 'Precios', 'shared_with_clients' => ['Andes Café', 'Río Azul']])
        ->assertOk()
        ->assertSee(['compartida con «Andes Café», pero su página padre «Comercial»', '"visible_to_clients":["Río Azul"]', '"effectively_visible":true']);

    wikiMcpAs($owner, $workspace)->tool(ListWikiPagesTool::class)
        ->assertSee('"title":"Precios"');
});

it('validates the visibility inputs against the kind of wiki', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'project' => $project] = wikiVisibilitySetup();
    $projectPage = Page::factory()->forProject($project)->create();
    $workspacePage = Page::factory()->create(['workspace_id' => $workspace->id]);

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $projectPage->uuid, 'shared_with_clients' => ['Andes Café']])
        ->assertHasErrors(['shared_with_clients solo aplica a la wiki del espacio']);

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $workspacePage->uuid, 'is_visible_to_client' => true])
        ->assertHasErrors(['indica shared_with_clients']);

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $workspacePage->uuid, 'shared_with_clients' => ['Cliente fantasma']])
        ->assertHasErrors(['No encontré la organización (client) «Cliente fantasma»']);

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $projectPage->uuid, 'title' => ''])
        ->assertHasErrors();

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $projectPage->uuid, 'is_visible_to_client' => 'quizás'])
        ->assertHasErrors();

    expect($projectPage->fresh()->is_visible_to_client)->toBeFalse()
        ->and($workspacePage->fresh()->is_visible_to_client)->toBeFalse();
});

it('lets only who can edit the page change its visibility, scoped to the workspace', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'otherProject' => $otherProject] = wikiVisibilitySetup();
    $foreign = Page::factory()->forProject($otherProject)->create();
    $workspacePage = Page::factory()->create(['workspace_id' => $workspace->id]);
    [, $otherWorkspace] = superAdminWithWorkspace();
    $outside = Page::factory()->create(['workspace_id' => $otherWorkspace->id]);

    foreach ([$foreign, $workspacePage, $outside] as $page) {
        wikiMcpAs($admin, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $page->uuid, 'is_visible_to_client' => true])
            ->assertHasErrors(["No encontré la página «{$page->uuid}» o no tienes acceso."]);

        expect($page->fresh()->is_visible_to_client)->toBeFalse();
    }
});

it('lists and creates pages in the own wiki of an organization', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'client' => $client, 'clientUser' => $clientUser] = wikiVisibilitySetup();
    Page::factory()->create(['workspace_id' => $workspace->id, 'title' => 'Del espacio']);

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['organization' => 'Andes Café', 'title' => 'Bienvenida', 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee(['"organization":{"uuid":"'.$client->uuid.'"', '"effectively_visible":true']);

    $root = Page::query()->where('title', 'Bienvenida')->sole();

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['parent_page' => $root->uuid, 'title' => 'Contactos', 'is_visible_to_client' => true])
        ->assertOk();

    $subpage = Page::query()->where('title', 'Contactos')->sole();

    expect($root->client_id)->toBe($client->id)
        ->and($root->project_id)->toBeNull()
        ->and($subpage->client_id)->toBe($client->id)
        ->and($subpage->parent_id)->toBe($root->id)
        ->and(app(ClientPortal::class)->canSeePage($clientUser, $subpage))->toBeTrue();

    wikiMcpAs($owner, $workspace)->tool(ListWikiPagesTool::class, ['organization' => $client->uuid])
        ->assertOk()
        ->assertSee(['"wiki":"Andes Café"', '"title":"Bienvenida"', '"title":"Contactos"', '"effectively_visible":true'])
        ->assertDontSee(['Del espacio', 'shared_with_clients']);

    wikiMcpAs($owner, $workspace)->tool(ListWikiPagesTool::class)
        ->assertSee('Del espacio')
        ->assertDontSee('Bienvenida');
});

it('warns when an organization page sits under a hidden parent', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'client' => $client] = wikiVisibilitySetup();
    $hidden = Page::factory()->forClient($client)->create(['title' => 'Interna']);

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['parent_page' => $hidden->uuid, 'title' => 'Manual', 'is_visible_to_client' => true])
        ->assertOk()
        ->assertSee(['"effectively_visible":false', 'su página padre «Interna»', 'los usuarios de la organización no la verán']);

    wikiMcpAs($owner, $workspace)->tool(ListWikiPagesTool::class, ['organization' => 'Andes Café'])
        ->assertSee('"title":"Manual","icon":null,"parent_page":"'.$hidden->uuid.'","is_visible_to_client":true,"effectively_visible":false');
});

it('validates the organization wiki inputs', function () {
    ['workspace' => $workspace, 'owner' => $owner, 'client' => $client, 'project' => $project] = wikiVisibilitySetup();
    $page = Page::factory()->forClient($client)->create();

    wikiMcpAs($owner, $workspace)->tool(CreateWikiPageTool::class, ['project' => $project->uuid, 'organization' => 'Andes Café', 'title' => 'Doble'])
        ->assertHasErrors(['Indica project o organization, no ambos']);

    wikiMcpAs($owner, $workspace)->tool(ListWikiPagesTool::class, ['organization' => 'Fantasma'])
        ->assertHasErrors(['No encontré la organización (client) «Fantasma»']);

    wikiMcpAs($owner, $workspace)->tool(UpdateWikiPageTool::class, ['page' => $page->uuid, 'shared_with_clients' => ['Andes Café']])
        ->assertHasErrors(['En una página de organización usa is_visible_to_client']);

    expect(Page::query()->where('title', 'Doble')->exists())->toBeFalse();
});

it('keeps organization wikis for the super admin', function () {
    ['workspace' => $workspace, 'admin' => $admin, 'client' => $client] = wikiVisibilitySetup();
    $page = Page::factory()->forClient($client)->create();

    wikiMcpAs($admin, $workspace)->tool(ListWikiPagesTool::class, ['organization' => 'Andes Café'])
        ->assertHasErrors(['La wiki de una organización solo está disponible para el Super admin.']);

    wikiMcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, ['organization' => 'Andes Café', 'title' => 'Intrusa'])
        ->assertHasErrors(['La wiki de una organización solo está disponible para el Super admin.']);

    wikiMcpAs($admin, $workspace)->tool(CreateWikiPageTool::class, ['parent_page' => $page->uuid, 'title' => 'Intrusa'])
        ->assertHasErrors(["No encontré la página «{$page->uuid}» o no tienes acceso."]);

    expect(Page::query()->where('title', 'Intrusa')->exists())->toBeFalse();
});

it('registers the update-wiki-page tool', function () {
    $tools = collect((new ReflectionProperty(WorkbenchServer::class, 'tools'))->getDefaultValue())
        ->map(fn (string $tool): string => class_basename($tool));

    expect($tools->all())->toContain('UpdateWikiPageTool');
});
