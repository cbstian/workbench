<?php

namespace App\Console\Commands;

use App\Actions\Tasks\GenerateRecurrenceOccurrence;
use App\Models\TaskRecurrence;
use Illuminate\Console\Command;
use Throwable;

/**
 * Creates the tasks of every recurring series that are due today (counting
 * the days each series creates them in advance). Runs daily from the
 * scheduler; a day the scheduler missed is caught up on the next run.
 */
class GenerateRecurringTasks extends Command
{
    /**
     * Most occurrences created for one series in one run, so a wrong rule
     * cannot flood a project.
     */
    private const int MAX_PER_SERIES = 60;

    /**
     * @var string
     */
    protected $signature = 'tasks:generate-recurring';

    /**
     * @var string
     */
    protected $description = 'Crea las tareas de las series recurrentes que corresponden hoy';

    public function handle(GenerateRecurrenceOccurrence $generate): int
    {
        $today = today()->toDateString();
        $created = 0;
        $failed = 0;

        TaskRecurrence::query()
            ->due($today)
            ->whereHas('project')
            ->orderBy('id')
            ->each(function (TaskRecurrence $recurrence) use ($generate, $today, &$created, &$failed): void {
                try {
                    for ($run = 0; $run < self::MAX_PER_SERIES; $run++) {
                        if ($generate->handle($recurrence) !== null) {
                            $created++;
                        }

                        if (! TaskRecurrence::query()->whereKey($recurrence->id)->due($today)->exists()) {
                            return;
                        }
                    }
                } catch (Throwable $exception) {
                    $failed++;
                    report($exception);
                    $this->components->error("Serie {$recurrence->id}: {$exception->getMessage()}");
                }
            });

        $this->components->info("Tareas recurrentes creadas: {$created}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
