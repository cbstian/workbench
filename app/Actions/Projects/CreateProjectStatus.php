<?php

namespace App\Actions\Projects;

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\ProjectStatus;

/**
 * Adds a task status to a project, after the existing ones (F-05, RN-06).
 *
 * The new status is not the initial one. Positions leave a gap of 1024, the
 * same spacing as the defaults, counting trashed rows so a restored status
 * does not collide.
 */
class CreateProjectStatus
{
    public function handle(Project $project, string $name, StatusCategory $category, ?string $color = null): ProjectStatus
    {
        return $project->statuses()->create([
            'name' => trim($name),
            'category' => $category,
            'color' => filled($color) ? strtolower($color) : null,
            'position' => ((int) $project->statuses()->withTrashed()->max('position')) + 1024,
            'is_initial' => false,
        ]);
    }
}
