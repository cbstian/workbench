<?php

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskChecklistItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskChecklistItem>
 */
class TaskChecklistItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'body' => fake()->sentence(4),
            'position' => 1024,
        ];
    }

    public function done(?User $by = null): static
    {
        return $this->state(fn (): array => [
            'completed_at' => now(),
            'completed_by_id' => $by?->id,
        ]);
    }
}
