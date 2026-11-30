<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;

/**
 * Adds existing users to a project team (RN-26).
 *
 * The caller decides who is eligible. This records who added them, the same
 * way the project settings page does.
 */
class AddProjectMembers
{
    /**
     * @param  list<int>  $userIds
     */
    public function handle(Project $project, User $actor, array $userIds): void
    {
        $userIds = array_values(array_unique(array_map(fn ($id): int => (int) $id, $userIds)));

        if ($userIds === []) {
            return;
        }

        $project->members()->attach(array_fill_keys($userIds, ['created_by_id' => $actor->id]));
    }
}
