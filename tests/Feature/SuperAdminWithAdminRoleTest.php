<?php

use App\Actions\Workspaces\GrantAdminRoleToSuperAdmin;
use App\Enums\WorkspaceRole;
use App\Livewire\Board\Index as BoardIndex;
use App\Livewire\Projects\Settings;
use App\Livewire\Users\Index as UsersIndex;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

/*
 * A super admin who also holds the admin role in their workspace (to be on
 * project teams and receive tasks) keeps everything the owner can do.
 */

/**
 * @return array{0: User, 1: Workspace}
 */
function superAdminAlsoAdmin(): array
{
    [$owner, $workspace] = superAdminWithWorkspace(['name' => 'Sebastián Dueño']);
    app(GrantAdminRoleToSuperAdmin::class)->handle($owner, $workspace);

    return [$owner->fresh(), $workspace];
}

it('still sees every project, not only the ones of their teams', function () {
    [$owner, $workspace] = superAdminAlsoAdmin();
    $mine = Project::factory()->for($workspace)->create(['name' => 'En mi equipo']);
    Project::factory()->for($workspace)->create(['name' => 'Sin mí']);
    $mine->members()->attach($owner);

    expect(Project::query()->visibleTo($owner, $workspace)->pluck('name')->sort()->values()->all())
        ->toBe(['En mi equipo', 'Sin mí']);

    $this->actingAs($owner)->get(route('projects.index'))
        ->assertOk()
        ->assertSeeText('En mi equipo')
        ->assertSeeText('Sin mí');

    Livewire::actingAs($owner)->test(BoardIndex::class)
        ->assertSeeText('En mi equipo')
        ->assertSeeText('Sin mí');
});

it('keeps the full menu and the owner-only abilities', function () {
    [$owner] = superAdminAlsoAdmin();

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Administración')
        ->assertSee(route('users.index'), escape: false)
        ->assertSee(route('roles.index'), escape: false)
        ->assertSee(route('clients.index'), escape: false)
        ->assertSee(route('workspaces.index'), escape: false)
        ->assertSee(route('trash.index'), escape: false)
        ->assertSee(route('wiki.index'), escape: false);

    expect($owner->can('manage-account'))->toBeTrue()
        ->and($owner->can('manage-workspace'))->toBeTrue()
        ->and($owner->can('view-dashboard'))->toBeTrue()
        ->and($owner->can('view-portal'))->toBeFalse();

    $this->actingAs($owner)->get(route('wiki.index'))->assertOk();
    $this->actingAs($owner)->get(route('clients.index'))->assertOk();
    $this->actingAs($owner)->get(route('roles.index'))->assertOk();
});

it('shows the super admin once, labelled Super admin, without self actions', function () {
    [$owner, $workspace] = superAdminAlsoAdmin();
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create(['name' => 'Ana Admin']);

    $component = Livewire::actingAs($owner)->test(UsersIndex::class)
        ->assertSeeText('Sebastián Dueño')
        ->assertSeeText('Super admin')
        ->assertSeeText('Ana Admin');

    expect($component->get('members')->where('id', $owner->id))->toHaveCount(1)
        ->and(substr_count($component->html(), "edit('{$owner->uuid}')"))->toBe(0)
        ->and(substr_count($component->html(), "edit('{$admin->uuid}')"))->toBe(1);
});

it('cannot be removed from the workspace, edited, deactivated or deleted from the users page', function () {
    [$owner, $workspace] = superAdminAlsoAdmin();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach($owner);

    Livewire::actingAs($owner)->test(UsersIndex::class)
        ->call('remove', $owner->uuid);

    expect($owner->roleIn($workspace))->toBe(WorkspaceRole::Admin)
        ->and($owner->isOnTeamOf($project))->toBeTrue();

    Livewire::actingAs($owner)->test(UsersIndex::class)->call('edit', $owner->uuid)->assertForbidden();
    Livewire::actingAs($owner)->test(UsersIndex::class)->call('toggleActive', $owner->uuid)->assertForbidden();
    Livewire::actingAs($owner)->test(UsersIndex::class)->call('delete', $owner->uuid)->assertForbidden();

    expect($owner->fresh()->isActive())->toBeTrue();
});

it('cannot be demoted, removed, deactivated or impersonated by an admin', function () {
    [$owner, $workspace] = superAdminAlsoAdmin();
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create();
    $project = Project::factory()->for($workspace)->create();
    $project->members()->attach([$owner->id, $admin->id]);

    $component = Livewire::actingAs($admin)->test(UsersIndex::class)
        ->assertSeeText('Super admin');

    expect(str_contains($component->html(), "edit('{$owner->uuid}')"))->toBeFalse();

    Livewire::actingAs($admin)->test(UsersIndex::class)->call('edit', $owner->uuid)->assertForbidden();
    Livewire::actingAs($admin)->test(UsersIndex::class)->call('remove', $owner->uuid)->assertForbidden();
    Livewire::actingAs($admin)->test(UsersIndex::class)->call('toggleActive', $owner->uuid)->assertForbidden();
    Livewire::actingAs($admin)->test(UsersIndex::class)->call('delete', $owner->uuid)->assertForbidden();
    Livewire::actingAs($admin)->test(UsersIndex::class)->call('impersonate', $owner->uuid)->assertForbidden();

    expect($owner->roleIn($workspace))->toBe(WorkspaceRole::Admin)
        ->and($owner->fresh()->isActive())->toBeTrue();
});

it('labels the super admin in the project team and its candidates', function () {
    [$owner, $workspace] = superAdminAlsoAdmin();
    $project = Project::factory()->for($workspace)->create();

    $component = Livewire::actingAs($owner)->test(Settings::class, ['project' => $project]);

    expect(collect($component->get('candidateOptions'))->firstWhere('value', $owner->id)['description'])
        ->toStartWith('Super admin');

    $component->set('newMemberIds', [$owner->id])->call('addMembers')->assertHasNoErrors()
        ->assertSeeText('Super admin');
});

it('keeps the workspace switcher without duplicates', function () {
    [$owner, $workspace] = superAdminAlsoAdmin();

    expect(Workspace::query()->visibleTo($owner)->pluck('id')->all())->toBe([$workspace->id]);
});
