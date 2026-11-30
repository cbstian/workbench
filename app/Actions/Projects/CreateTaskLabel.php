<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\TaskLabel;

/**
 * Adds a task label to a project. Projects start without labels (RN-06).
 */
class CreateTaskLabel
{
    public function handle(Project $project, string $name, ?string $color = null): TaskLabel
    {
        return $project->taskLabels()->create([
            'name' => trim($name),
            'color' => filled($color) ? strtolower($color) : null,
        ]);
    }
}
