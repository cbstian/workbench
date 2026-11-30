<?php

namespace App\Support;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may connect an MCP client, and to which workspace. It is the single
 * source of the rule; the consent screen and the MCP middleware ask it.
 *
 * Only the super admin (owner of the account) and workspace admins. Members
 * and client users never get MCP access. Once connected, the MCP tools apply
 * the same policies as the web app.
 */
final class McpAccess
{
    /**
     * Workspaces the user may pin an MCP connection to, by name.
     *
     * @return Collection<int, Workspace>
     */
    public function eligibleWorkspaces(User $user): Collection
    {
        if (! $user->isActive()) {
            return new Collection;
        }

        $ownedAccountId = $user->ownedAccount?->id;

        return Workspace::query()
            ->where(function ($query) use ($user, $ownedAccountId): void {
                $query->whereHas('members', fn ($members) => $members
                    ->whereKey($user->id)
                    ->where('workspace_user.role', WorkspaceRole::Admin->value));

                if ($ownedAccountId !== null) {
                    $query->orWhere('account_id', $ownedAccountId);
                }
            })
            ->orderBy('name')
            ->get();
    }

    public function canUse(User $user, Workspace $workspace): bool
    {
        return $user->isActive()
            && ! $workspace->trashed()
            && ($user->ownsWorkspace($workspace) || $user->roleIn($workspace) === WorkspaceRole::Admin);
    }
}
