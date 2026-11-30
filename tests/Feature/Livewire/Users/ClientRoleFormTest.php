<?php

use App\Enums\WorkspaceRole;
use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Users\Index;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

/*
 * Bug: creating a client user failed with «Un usuario cliente debe pertenecer
 * al menos a un cliente.» although a client was selected. The TallStackUI
 * select keeps its Alpine state (wire:ignore.self) and is entangled with the
 * property it was first rendered for. Switching the role morphed the projects
 * select into the clients one, so the chosen client landed in project_ids.
 * Each field of the form now has its own wire:key, so Livewire replaces it.
 */

it('renders the clients and projects selects under their own wire:key', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    Client::factory()->for($workspace)->create(['name' => 'Andes Café']);

    $component = Livewire::actingAs($owner)->test(Index::class)->call('create');

    expect($component->html())
        ->toContain('wire:key="user-form-role"')
        ->toContain('wire:key="user-form-projects"')
        ->not->toContain('wire:key="user-form-clients"');

    $component->set('form.role', 'client');

    expect($component->html())
        ->toContain('wire:key="user-form-clients"')
        ->not->toContain('wire:key="user-form-projects"')
        ->and(collect($component->get('clientOptions'))->pluck('label')->all())->toBe(['Andes Café']);
});

it('creates a client user with a client created just before on the clients page', function () {
    [$owner, $workspace] = superAdminWithWorkspace();

    Livewire::actingAs($owner)->test(ClientsIndex::class)
        ->call('create')
        ->set('form.name', 'Cliente nuevo')
        ->call('save')
        ->assertHasNoErrors();

    $client = Client::query()->where('name', 'Cliente nuevo')->sole();

    $component = Livewire::actingAs($owner)->test(Index::class)
        ->call('create')
        ->set('form.name', 'Carla Cliente')
        ->set('form.email', 'carla@example.com')
        ->set('form.password', 'secreto123')
        ->set('form.role', 'client');

    expect(collect($component->get('clientOptions'))->pluck('value')->all())->toContain($client->id);

    $component->set('form.client_ids', [$client->id])
        ->call('save')
        ->assertHasNoErrors();

    $user = User::query()->where('email', 'carla@example.com')->sole();

    expect($user->roleIn($workspace))->toBe(WorkspaceRole::Client)
        ->and($user->clients()->pluck('clients.id')->all())->toBe([$client->id]);
});

it('still asks for a client when none is chosen', function () {
    [$owner] = superAdminWithWorkspace();

    Livewire::actingAs($owner)->test(Index::class)
        ->call('create')
        ->set('form.name', 'Sin cliente')
        ->set('form.email', 'sin@example.com')
        ->set('form.password', 'secreto123')
        ->set('form.role', 'client')
        ->call('save')
        ->assertHasErrors(['form.client_ids' => 'required']);
});

it('turns a client user back into a member with projects', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = Client::factory()->for($workspace)->create();
    $project = Project::factory()->for($workspace)->create();
    $user = User::factory()->memberOf($workspace, WorkspaceRole::Client)->create(['account_id' => $workspace->account_id]);
    $user->clients()->withPivotValue('workspace_id', $workspace->id)->attach($client);

    $component = Livewire::actingAs($owner)->test(Index::class)
        ->call('edit', $user->uuid)
        ->assertSet('form.client_ids', [$client->id]);

    expect($component->html())->toContain('wire:key="user-form-clients"');

    $component->set('form.role', 'member');

    expect($component->html())->toContain('wire:key="user-form-projects"');

    $component->set('form.project_ids', [$project->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($user->roleIn($workspace))->toBe(WorkspaceRole::Member)
        ->and($user->clients()->count())->toBe(0)
        ->and($user->isOnTeamOf($project))->toBeTrue();
});
