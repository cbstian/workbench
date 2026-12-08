<?php

namespace Database\Factories;

use App\Enums\MonthlyRecurrenceMode;
use App\Enums\RecurrenceFrequency;
use App\Models\Project;
use App\Models\ProjectPriority;
use App\Models\ProjectStatus;
use App\Models\TaskRecurrence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A daily series starting today, due today, with the project's initial values.
 *
 * @extends Factory<TaskRecurrence>
 */
class TaskRecurrenceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'status_id' => fn (array $attributes): int => (int) ProjectStatus::query()
                ->where('project_id', $attributes['project_id'])->where('is_initial', true)->value('id'),
            'priority_id' => fn (array $attributes): int => (int) ProjectPriority::query()
                ->where('project_id', $attributes['project_id'])->where('is_initial', true)->value('id'),
            'name' => fake()->randomElement(['Revisar correo de clientes', 'Reporte semanal', 'Declaración mensual', 'Respaldo de documentos']),
            'description' => null,
            'assignee_ids' => [],
            'label_ids' => [],
            'subtask_names' => [],
            'duration_days' => 0,
            'frequency' => RecurrenceFrequency::Daily,
            'interval' => 1,
            'weekdays' => [],
            'starts_on' => today()->toDateString(),
            'lead_days' => 0,
            'next_occurrence_on' => today()->toDateString(),
            'created_by_id' => fn (array $attributes): int => Project::query()->findOrFail($attributes['project_id'])->workspace->account->owner_id,
        ];
    }

    /**
     * Every week on the given ISO weekdays.
     *
     * @param  list<int>  $weekdays
     */
    public function weekly(array $weekdays): static
    {
        return $this->state(fn (): array => ['frequency' => RecurrenceFrequency::Weekly, 'weekdays' => $weekdays]);
    }

    /**
     * Every month on a day number.
     */
    public function monthly(int $day): static
    {
        return $this->state(fn (): array => [
            'frequency' => RecurrenceFrequency::Monthly,
            'monthly_mode' => MonthlyRecurrenceMode::DayOfMonth,
            'month_day' => $day,
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (): array => ['paused_at' => now()]);
    }
}
