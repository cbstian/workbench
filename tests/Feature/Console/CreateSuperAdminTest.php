<?php

use App\Enums\WorkspaceRole;
use App\Livewire\Workspaces\Index as WorkspacesIndex;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

it('creates a super admin with their account from the console (F-01)', function () {
    $this->artisan('workbench:super-admin', [
        '--name' => 'Sebastián',
        '--email' => 'Seba@Example.com',
        '--password' => 'secreto123',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'seba@example.com')->sole();

    expect($user->isSuperAdmin())->toBeTrue()
        ->and($user->account_id)->toBe($user->ownedAccount->id)
        ->and($user->ownedAccount->name)->toBe('Sebastián');
});

it('rejects a taken email or a short password', function () {
    User::factory()->create(['email' => 'tomado@example.com']);

    $this->artisan('workbench:super-admin', ['--name' => 'X', '--email' => 'tomado@example.com', '--password' => 'secreto123'])->assertFailed();
    $this->artisan('workbench:super-admin', ['--name' => 'X', '--email' => 'nuevo@example.com', '--password' => 'corta'])->assertFailed();

    expect(User::query()->where('email', 'nuevo@example.com')->exists())->toBeFalse();
});

it('creates a first workspace where the super admin is also admin', function () {
    $this->artisan('workbench:super-admin', [
        '--name' => 'Sebastián',
        '--email' => 'seba@example.com',
        '--password' => 'secreto123',
        '--workspace' => 'Procodigo',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'seba@example.com')->sole();
    $workspace = $user->ownedAccount->workspaces()->sole();

    expect($workspace->name)->toBe('Procodigo')
        ->and($user->ownsWorkspace($workspace))->toBeTrue()
        ->and($user->roleIn($workspace))->toBe(WorkspaceRole::Admin)
        ->and($user->withinWorkspaceTeam($workspace, fn () => $user->hasRole('admin')))->toBeTrue();
});

it('makes the super admin admin of the workspaces they create later', function () {
    $this->artisan('workbench:super-admin', ['--name' => 'Seba', '--email' => 'seba@example.com', '--password' => 'secreto123'])->assertSuccessful();

    $user = User::query()->where('email', 'seba@example.com')->sole();

    Livewire::actingAs($user)
        ->test(WorkspacesIndex::class)
        ->call('create')
        ->set('form.name', 'Procodigo')
        ->call('save')
        ->assertHasNoErrors();

    $workspace = Workspace::query()->where('name', 'Procodigo')->sole();

    expect($user->roleIn($workspace))->toBe(WorkspaceRole::Admin)
        ->and($user->withinWorkspaceTeam($workspace, fn () => $user->hasRole('admin')))->toBeTrue();
});
