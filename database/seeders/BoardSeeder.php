<?php

namespace Database\Seeders;

use App\Enums\ProjectPriorityLevel;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Dated tasks around the current week for the demo workspace, so the board
 * has something to show, plus priorities, due dates and a couple of paused
 * projects.
 */
class BoardSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const TASKS = ['Informe semanal', 'Integración API', 'Respaldo', 'Diseño', 'Revisión', 'Publicación', 'Llamada con cliente', 'Deploy', 'Reporte', 'Fix'];

    public function run(): void
    {
        $owner = User::query()->where('email', 'demo@workbench.test')->first();

        if ($owner === null) {
            return;
        }

        $workspace = $owner->ownedWorkspaces()->first();

        if ($workspace === null || Task::query()->where('workspace_id', $workspace->id)->whereIn('name', self::TASKS)->exists()) {
            return;
        }

        $projects = Project::query()->where('workspace_id', $workspace->id)->orderBy('id')->get();
        $levels = ProjectPriorityLevel::cases();
        $today = today()->startOfDay();
        $monday = $today->copy()->startOfWeek(Carbon::MONDAY);

        foreach ($projects as $index => $project) {
            $project->forceFill([
                'priority' => $levels[$index % count($levels)],
                'board_position' => ($index + 1) * 1024,
                'due_on' => null,
                'paused_at' => null,
                'paused_by_id' => null,
            ])->save();
        }

        $projects->get(1)?->forceFill([
            'priority' => ProjectPriorityLevel::Urgent,
            'due_on' => $today->copy()->subDays(3)->toDateString(),
        ])->save();

        $projects->get(2)?->forceFill([
            'priority' => ProjectPriorityLevel::High,
            'due_on' => $today->copy()->subDay()->toDateString(),
        ])->save();

        $projects->get(4)?->forceFill([
            'priority' => ProjectPriorityLevel::Medium,
            'due_on' => $today->copy()->addDays(12)->toDateString(),
        ])->save();

        foreach ([3, 8] as $pausedIndex) {
            $projects->get($pausedIndex)?->forceFill([
                'paused_at' => now(),
                'paused_by_id' => $owner->id,
            ])->save();
        }

        foreach ($projects->take(12)->values() as $index => $project) {
            $statuses = $project->statuses()->pluck('id')->all();
            $priorities = $project->priorities()->pluck('id')->all();

            foreach (range(0, 2) as $slot) {
                $offset = ($index + $slot * 2) % 6;
                $length = ($index + $slot) % 3;
                $startsOn = $monday->copy()->addDays($offset);

                $task = Task::factory()->for($project)->create([
                    'name' => self::TASKS[($index + $slot) % count(self::TASKS)],
                    'created_by_id' => $owner->id,
                    'status_id' => $statuses[($index + $slot) % count($statuses)],
                    'priority_id' => $priorities[($index * 2 + $slot) % count($priorities)],
                    'starts_on' => $slot === 2 ? null : $startsOn->toDateString(),
                    'ends_on' => $startsOn->copy()->addDays($length)->toDateString(),
                    'position' => ($slot + 1) * 1024,
                ]);

                if ($index === 0 && $slot === 0) {
                    Task::factory()->subtaskOf($task)->create([
                        'name' => 'Borrador',
                        'starts_on' => $startsOn->toDateString(),
                        'ends_on' => $startsOn->toDateString(),
                    ]);
                }
            }

            Task::factory()->for($project)->create([
                'name' => 'Pendiente sin fecha',
                'created_by_id' => $owner->id,
                'position' => 4 * 1024,
            ]);
        }
    }
}
