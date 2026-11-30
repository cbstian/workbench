<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\McpAccess;

it('lets the super admin and workspace admins connect, never members or client users', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $otherWorkspace = Workspace::factory()->create(['name' => 'Ajeno']);
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create();
    $member = User::factory()->memberOf($workspace)->create();
    $clientUser = User::factory()->memberOf($workspace, WorkspaceRole::Client)->create();
    $access = app(McpAccess::class);

    expect($access->eligibleWorkspaces($owner)->pluck('id')->all())->toBe([$workspace->id])
        ->and($access->eligibleWorkspaces($admin)->pluck('id')->all())->toBe([$workspace->id])
        ->and($access->eligibleWorkspaces($member))->toBeEmpty()
        ->and($access->eligibleWorkspaces($clientUser))->toBeEmpty()
        ->and($access->canUse($admin, $workspace))->toBeTrue()
        ->and($access->canUse($admin, $otherWorkspace))->toBeFalse()
        ->and($access->canUse($member, $workspace))->toBeFalse()
        ->and($access->canUse($clientUser, $workspace))->toBeFalse();
});

it('denies deactivated users and trashed workspaces', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->deactivated()->create();
    $access = app(McpAccess::class);

    expect($access->eligibleWorkspaces($admin))->toBeEmpty();

    $workspace->delete();

    expect($access->eligibleWorkspaces($owner))->toBeEmpty()
        ->and($access->canUse($owner, $workspace))->toBeFalse();
});
