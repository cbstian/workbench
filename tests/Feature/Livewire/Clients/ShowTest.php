<?php

use App\Enums\StatusCategory;
use App\Livewire\Clients\Show;
use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

it('redirects guests to the login screen', function () {
    $client = Client::factory()->create();

    $this->get(route('clients.show', $client))->assertRedirect(route('login'));
});

it('only lets the super admin open an organization', function () {
    [, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create();
    $member = User::factory()->memberOf($workspace)->create();

    $this->actingAs($member)->get(route('clients.show', $client))->assertForbidden();
});

it('summarizes the projects, progress and users of the organization', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create(['name' => 'Sistema Ventas']);
    $api = Project::factory()->for($workspace)->for($client)->create(['name' => 'Servicio API']);
    Project::factory()->for($workspace)->for($client)->create(['name' => 'Servicio Web']);
    Project::factory()->for($workspace)->create(['name' => 'Proyecto suelto']);
    Task::factory()->for($api)->count(3)->create();
    Task::factory()->for($api)->create([
        'status_id' => $api->statuses()->where('category', StatusCategory::Completed)->value('id'),
        'completed_at' => now(),
    ]);

    expect(Client::query()->whereKey($client->id)->withSummary()->sole()->progressSummary())
        ->toMatchArray(['projects' => 2, 'tasks' => 4, 'closed' => 1, 'open' => 3, 'percent' => 25]);

    $this->actingAs($owner)
        ->get(route('clients.show', $client))
        ->assertOk()
        ->assertSeeLivewire(Show::class);

    Livewire::test(Show::class, ['client' => $client])
        ->assertSeeText('Servicio API')
        ->assertSeeText('Servicio Web')
        ->assertSeeText('25 % de avance')
        ->assertDontSeeText('Proyecto suelto');
});

it('shows its own wiki and creates pages in it', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create();
    Page::factory()->forClient($client)->create(['title' => 'Arquitectura general']);
    Page::factory()->for($workspace)->create(['title' => 'Página del espacio']);

    $component = Livewire::actingAs($owner)
        ->withQueryParams(['vista' => 'wiki'])
        ->test(Show::class, ['client' => $client])
        ->assertSeeText('Arquitectura general')
        ->assertDontSeeText('Página del espacio')
        ->call('create')
        ->set('title', 'Convenciones')
        ->call('save')
        ->assertHasNoErrors();

    $page = Page::query()->where('title', 'Convenciones')->sole();

    expect($page->client_id)->toBe($client->id)
        ->and($page->project_id)->toBeNull()
        ->and($page->isClientPage())->toBeTrue();
    $component->assertRedirect(route('pages.show', ['page' => $page, 'edit' => 1]));
});

it('lists the pages of the organization projects only', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create();
    $project = Project::factory()->for($workspace)->for($client)->create(['name' => 'Servicio API']);
    $root = Page::factory()->forProject($project)->create(['title' => 'Endpoints']);
    Page::factory()->childOf($root)->create(['title' => 'Autenticación']);
    Page::factory()->forProject($project)->create(['title' => 'Borrador'])->delete();
    Page::factory()->forProject(Project::factory()->for($workspace)->create())->create(['title' => 'Página ajena']);

    Livewire::actingAs($owner)
        ->withQueryParams(['vista' => 'paginas'])
        ->test(Show::class, ['client' => $client])
        ->assertSeeText('Endpoints')
        ->assertSeeText('Autenticación')
        ->assertDontSeeText('Borrador')
        ->assertDontSeeText('Página ajena')
        ->set('search', 'auten')
        ->assertSeeText('Autenticación')
        ->assertDontSeeText('Endpoints');
});
