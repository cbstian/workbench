<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Dated tasks around the current week for the demo workspace, so the board
 * and the dashboard have something to show: work for every day, a few
 * overdue tasks, closed ones, assignees, project due dates and a couple of
 * paused projects. The last project is left without tasks on purpose.
 */
class BoardSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const TASKS = [
        'Reunión de avance', 'Diseñar maqueta', 'Integrar pagos', 'Deploy a producción', 'Revisar con cliente',
        'Corregir errores', 'Respaldo semanal', 'Informe mensual', 'Actualizar dependencias', 'Pruebas de carga',
        'Escribir documentación', 'Optimizar consultas', 'Preparar propuesta', 'Migrar datos', 'Revisar permisos',
        'Publicar versión', 'Configurar dominio', 'Cargar catálogo',
    ];

    /**
     * Tasks that ended before today and are still open, by project position.
     *
     * @var array<int, array{0: string, 1: int}>
     */
    private const OVERDUE = [
        1 => ['Enviar build a revisión', 4],
        2 => ['Validar certificado SII', 2],
        5 => ['Mapear campos del ERP', 3],
        10 => ['Rotar credenciales', 1],
    ];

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
        $today = today()->startOfDay();
        $monday = $today->copy()->startOfWeek(Carbon::MONDAY);

        foreach ($projects as $index => $project) {
            $project->forceFill([
                'board_position' => ($index + 1) * 1024,
                'due_on' => null,
                'paused_at' => null,
                'paused_by_id' => null,
            ])->save();
        }

        // Project due dates: two already past (overdue), others coming up.
        $dueOffsets = [1 => -3, 2 => -1, 0 => 9, 4 => 12, 11 => 20];

        foreach ($dueOffsets as $position => $days) {
            $projects->get($position)?->forceFill(['due_on' => $today->copy()->addDays($days)->toDateString()])->save();
        }

        foreach ([3, 8] as $pausedIndex) {
            $projects->get($pausedIndex)?->forceFill([
                'paused_at' => now(),
                'paused_by_id' => $owner->id,
            ])->save();
        }

        $taskNumber = 0;

        foreach ($projects->take(max($projects->count() - 1, 0))->values() as $index => $project) {
            $statuses = $project->statuses()->pluck('id', 'name');
            $priorities = $project->priorities()->orderBy('position')->pluck('id')->all();
            $team = $project->members()->pluck('users.id')->all();

            // The owner works on every demo project, so tasks can be assigned to them.
            $project->members()->syncWithoutDetaching([$owner->id => ['created_by_id' => $owner->id]]);
            $isPaused = in_array($index, [3, 8], true);

            $assign = function (Task $task, int $n) use ($owner, $team): void {
                $ids = [$owner->id];

                if ($team !== [] && $n % 2 === 0) {
                    $ids[] = $team[$n % count($team)];
                }

                $task->assignees()->syncWithoutDetaching(array_values(array_unique($ids)));
            };

            // Closed work from last week.
            $done = Task::factory()->for($project)->create([
                'name' => self::TASKS[($index + 7) % count(self::TASKS)],
                'created_by_id' => $owner->id,
                'status_id' => $statuses['Hecho'],
                'priority_id' => $priorities[2],
                'starts_on' => $monday->copy()->subDays(7 - $index % 4)->toDateString(),
                'ends_on' => $monday->copy()->subDays(6 - $index % 4)->toDateString(),
                'position' => 1024,
            ]);
            $assign($done, $taskNumber++);

            if (isset(self::OVERDUE[$index])) {
                [$name, $daysLate] = self::OVERDUE[$index];

                $late = Task::factory()->for($project)->create([
                    'name' => $name,
                    'created_by_id' => $owner->id,
                    'status_id' => $statuses['En curso'],
                    'priority_id' => $priorities[4],
                    'starts_on' => $today->copy()->subDays($daysLate + 2)->toDateString(),
                    'ends_on' => $today->copy()->subDays($daysLate)->toDateString(),
                    'position' => 2048,
                ]);
                $assign($late, $taskNumber++);
            }

            if ($isPaused) {
                continue;
            }

            foreach (range(0, 2) as $slot) {
                // Slot 0 is today's work for most projects; the rest spreads over the week.
                $offset = $slot === 0 ? ($index % 3 === 2 ? 1 : 0) : 1 + ($index + $slot * 2) % 4;
                $length = ($index + $slot) % 3;
                $startsOn = $monday->copy()->addDays($offset);
                $status = match (true) {
                    $slot === 0 && $offset === 0 && $index % 5 === 4 => 'Hecho',
                    $slot === 0 && $offset === 0 => 'En curso',
                    $slot === 2 => 'Backlog',
                    default => 'Por hacer',
                };

                $task = Task::factory()->for($project)->create([
                    'name' => self::TASKS[($index * 3 + $slot) % count(self::TASKS)],
                    'created_by_id' => $owner->id,
                    'status_id' => $statuses[$status],
                    'priority_id' => $priorities[($index * 2 + $slot) % count($priorities)],
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $startsOn->copy()->addDays($length)->toDateString(),
                    'position' => ($slot + 3) * 1024,
                ]);
                $assign($task, $taskNumber++);

                if ($index === 0 && $slot === 1) {
                    foreach (['Diseño del carrito', 'Pasarela de pago'] as $n => $subtask) {
                        Task::factory()->subtaskOf($task)->create([
                            'name' => $subtask,
                            'status_id' => $statuses[$n === 0 ? 'Hecho' : 'En curso'],
                            'starts_on' => $startsOn->toDateString(),
                            'ends_on' => $startsOn->copy()->addDays($length)->toDateString(),
                        ]);
                    }
                }
            }

            if ($index % 4 === 0) {
                Task::factory()->for($project)->create([
                    'name' => 'Ideas para la próxima versión',
                    'created_by_id' => $owner->id,
                    'position' => 7 * 1024,
                ]);
            }
        }
    }
}
