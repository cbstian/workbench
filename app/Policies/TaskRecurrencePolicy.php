<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Project;
use App\Models\TaskRecurrence;
use App\Models\User;

/**
 * Recurring task series. Whoever may create tasks in a project creates a
 * series; the super admin, the project's admins and the series' creator
 * change, pause and delete it.
 */
class TaskRecurrencePolicy
{
    public function view(User $user, TaskRecurrence $recurrence): bool
    {
        $project = $recurrence->project;

        if ($project === null || $project->workspace === null) {
            return false;
        }

        return $user->ownsWorkspace($project->workspace)
            || ($user->isOnTeamOf($project) && $user->hasWorkspacePermission($project->workspace_id, Permission::TasksView));
    }

    public function create(User $user, Project $project): bool
    {
        if ($user->ownsWorkspace($project->workspace)) {
            return true;
        }

        return $user->isOnTeamOf($project)
            && $user->hasWorkspacePermission($project->workspace_id, Permission::TasksCreate);
    }

    public function update(User $user, TaskRecurrence $recurrence): bool
    {
        $project = $recurrence->project;

        if ($project === null || $project->workspace === null) {
            return false;
        }

        if ($user->ownsWorkspace($project->workspace)) {
            return true;
        }

        if (! $user->isOnTeamOf($project)) {
            return false;
        }

        return $user->hasWorkspacePermission($project->workspace_id, Permission::TasksUpdateAny)
            || ($recurrence->created_by_id === $user->id && $user->hasWorkspacePermission($project->workspace_id, Permission::TasksCreate));
    }

    /**
     * Send to the trash: same rule as editing.
     */
    public function delete(User $user, TaskRecurrence $recurrence): bool
    {
        return $this->update($user, $recurrence);
    }
}
