<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Gives the super admin of a workspace the admin role in it, so they can be
 * on project teams and be assigned to tasks (RN-18) besides owning the account.
 *
 * Goes through the WorkspaceMember pivot, so workspace_user.role and the
 * spatie role of the workspace team stay in sync (D-04). Idempotent.
 */
class GrantAdminRoleToSuperAdmin
{
    public const GRANTED = 'granted';

    public const UPGRADED = 'upgraded';

    public const UNCHANGED = 'unchanged';

    /**
     * @return self::GRANTED|self::UPGRADED|self::UNCHANGED
     */
    public function handle(User $owner, Workspace $workspace): string
    {
        if (! $owner->ownsWorkspace($workspace)) {
            throw new InvalidArgumentException("{$owner->email} no es Super admin de {$workspace->name}.");
        }

        return DB::transaction(function () use ($owner, $workspace): string {
            $current = $owner->roleIn($workspace);

            if ($current === null) {
                $workspace->members()->attach($owner->id, ['role' => WorkspaceRole::Admin->value, 'created_by_id' => $owner->id]);

                return self::GRANTED;
            }

            if ($current !== WorkspaceRole::Admin) {
                // An internal role cannot keep client links (RN-04).
                DB::table('client_user')->where(['workspace_id' => $workspace->id, 'user_id' => $owner->id])->delete();

                $workspace->members()->updateExistingPivot($owner->id, ['role' => WorkspaceRole::Admin->value]);

                return self::UPGRADED;
            }

            $hasSpatieRole = $owner->withinWorkspaceTeam($workspace, fn (): bool => $owner->hasRole(WorkspaceRole::Admin->value));

            if (! $hasSpatieRole) {
                $owner->withinWorkspaceTeam($workspace, fn () => $owner->syncRoles([WorkspaceRole::Admin->value]));
            }

            return self::UNCHANGED;
        });
    }
}
