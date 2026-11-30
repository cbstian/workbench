<?php

use App\Actions\Tasks\CreateTask;
use App\Enums\WorkspaceRole;
use App\Livewire\Projects\Settings;
use App\Models\Account;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

function spatieRoleIn(User $user, Workspace $workspace): array
{
    return $user->withinWorkspaceTeam($workspace, fn (): array => $user->getRoleNames()->all());
}

it('gives the super admin the admin role in every workspace of their account', function () {
    [$owner, $first] = superAdminWithWorkspace(['email' => 'seba@example.com']);
    $second = Workspace::factory()->for($owner->ownedAccount)->create(['name' => 'Segundo']);

    $this->artisan('workbench:grant-admin', ['email' => 'Seba@Example.com'])
        ->expectsOutputToContain('rol admin asignado')
        ->assertSuccessful();

    foreach ([$first, $second] as $workspace) {
        expect($owner->roleIn($workspace))->toBe(WorkspaceRole::Admin)
            ->and(spatieRoleIn($owner, $workspace))->toBe(['admin']);
    }
});

it('limits the change to one workspace by name or uuid', function () {
    [$owner, $first] = superAdminWithWorkspace(['email' => 'seba@example.com']);
    $second = Workspace::factory()->for($owner->ownedAccount)->create(['name' => 'Procodigo']);

    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com', '--workspace' => 'procodigo'])->assertSuccessful();

    expect($owner->roleIn($second))->toBe(WorkspaceRole::Admin)
        ->and($owner->roleIn($first))->toBeNull();

    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com', '--workspace' => $first->uuid])->assertSuccessful();

    expect($owner->roleIn($first))->toBe(WorkspaceRole::Admin);
});

it('is idempotent', function () {
    [$owner, $workspace] = superAdminWithWorkspace(['email' => 'seba@example.com']);

    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com'])->assertSuccessful();
    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com'])
        ->expectsOutputToContain('ya era admin')
        ->assertSuccessful();

    expect($workspace->members()->whereKey($owner->id)->count())->toBe(1)
        ->and(spatieRoleIn($owner, $workspace))->toBe(['admin']);
});

it('upgrades a member or client role of the super admin to admin, keeping spatie in sync', function (WorkspaceRole $role) {
    [$owner, $workspace] = superAdminWithWorkspace(['email' => 'seba@example.com']);
    $workspace->members()->attach($owner->id, ['role' => $role->value]);

    if ($role === WorkspaceRole::Client) {
        $owner->clients()->withPivotValue('workspace_id', $workspace->id)->attach(Client::factory()->for($workspace)->create());
    }

    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com'])
        ->expectsOutputToContain('cambiado a admin')
        ->assertSuccessful();

    expect($owner->roleIn($workspace))->toBe(WorkspaceRole::Admin)
        ->and(spatieRoleIn($owner, $workspace))->toBe(['admin'])
        ->and($owner->clients()->count())->toBe(0);
})->with([WorkspaceRole::Member, WorkspaceRole::Client]);

it('rejects unknown users, users who are not super admin and workspaces of other accounts', function () {
    [, $workspace] = superAdminWithWorkspace();
    User::factory()->memberOf($workspace, WorkspaceRole::Member)->create(['email' => 'miembro@example.com']);
    [$other] = superAdminWithWorkspace(['email' => 'otro@example.com']);

    $this->artisan('workbench:grant-admin', ['email' => 'nadie@example.com'])
        ->expectsOutputToContain('No existe un usuario')
        ->assertFailed();

    $this->artisan('workbench:grant-admin', ['email' => 'miembro@example.com'])
        ->expectsOutputToContain('no es Super admin')
        ->assertFailed();

    $this->artisan('workbench:grant-admin', ['email' => 'otro@example.com', '--workspace' => $workspace->uuid])
        ->expectsOutputToContain('pertenece a otra cuenta')
        ->assertFailed();

    $this->artisan('workbench:grant-admin', ['email' => 'otro@example.com', '--workspace' => 'No existe'])
        ->expectsOutputToContain('No existe el espacio')
        ->assertFailed();

    expect($other->roleIn($workspace))->toBeNull();
});

it('warns when the super admin has no workspaces yet', function () {
    $owner = User::factory()->create(['email' => 'seba@example.com']);
    Account::openFor($owner);

    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com'])
        ->expectsOutputToContain('aún no tiene espacios')
        ->assertSuccessful();
});

it('lets the super admin join project teams and be assigned to tasks afterwards', function () {
    [$owner, $workspace] = superAdminWithWorkspace(['email' => 'seba@example.com']);
    $project = Project::factory()->for($workspace)->create();

    $this->artisan('workbench:grant-admin', ['email' => 'seba@example.com'])->assertSuccessful();

    Livewire::actingAs($owner)
        ->test(Settings::class, ['project' => $project])
        ->set('newMemberIds', [$owner->id])
        ->call('addMembers')
        ->assertHasNoErrors();

    $task = app(CreateTask::class)->handle($project, $owner, ['name' => 'Revisar migración'], [$owner->id]);

    expect($owner->isOnTeamOf($project))->toBeTrue()
        ->and($task->assignees()->whereKey($owner->id)->exists())->toBeTrue();
});
