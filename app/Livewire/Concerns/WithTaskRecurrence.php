<?php

namespace App\Livewire\Concerns;

use App\Actions\Tasks\SaveTaskRecurrence;
use App\Enums\MonthlyRecurrenceMode;
use App\Enums\RecurrenceFrequency;
use App\Livewire\Forms\TaskForm;
use App\Livewire\Forms\TaskRecurrenceForm;
use App\Models\Task;
use App\Models\TaskRecurrence;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;

/**
 * Repetition fields (resources/views/livewire/tasks/partials/recurrence-fields.blade.php)
 * of a component with a TaskForm `$form` and a TaskRecurrenceForm `$recurrence`:
 * select options, a preview of the next dates and, for a task form, turning
 * the task into the first occurrence of a new series.
 *
 * @property TaskForm $form
 * @property TaskRecurrenceForm $recurrence
 */
trait WithTaskRecurrence
{
    /**
     * Spanish weekday names by ISO number.
     *
     * @var array<int, string>
     */
    private const array RECURRENCE_WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    /**
     * Date the series is anchored on.
     */
    protected function recurrenceAnchor(): ?string
    {
        return $this->form->starts_on ?: ($this->form->ends_on ?: null);
    }

    /**
     * Date from which the preview lists the coming occurrences.
     */
    protected function recurrencePreviewFrom(): ?string
    {
        $anchor = $this->recurrenceAnchor();

        return $anchor === null ? null : CarbonImmutable::parse($anchor)->addDay()->toDateString();
    }

    /**
     * Occurrences already counted against the cap (the task itself).
     */
    protected function recurrenceOccurrencesUsed(): int
    {
        return 1;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function frequencyOptions(): array
    {
        return array_map(fn (RecurrenceFrequency $frequency): array => ['label' => $frequency->label(), 'value' => $frequency->value], RecurrenceFrequency::cases());
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function monthlyModeOptions(): array
    {
        return array_map(fn (MonthlyRecurrenceMode $mode): array => ['label' => $mode->label(), 'value' => $mode->value], MonthlyRecurrenceMode::cases());
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function weekdayOptions(): array
    {
        return collect(self::RECURRENCE_WEEKDAYS)->map(fn (string $name, int $day): array => ['label' => $name, 'value' => $day])->values()->all();
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function weekOfMonthOptions(): array
    {
        return [
            ['label' => 'Primer', 'value' => 1],
            ['label' => 'Segundo', 'value' => 2],
            ['label' => 'Tercer', 'value' => 3],
            ['label' => 'Cuarto', 'value' => 4],
            ['label' => 'Último', 'value' => -1],
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function recurrenceEndOptions(): array
    {
        return [
            ['label' => 'Nunca', 'value' => 'never'],
            ['label' => 'En una fecha', 'value' => 'on_date'],
            ['label' => 'Después de N veces', 'value' => 'after_count'],
        ];
    }

    /**
     * The rule in words and its next dates, or nulls while it is incomplete.
     *
     * @return array{summary: string|null, dates: list<string>}
     */
    #[Computed]
    public function recurrencePreview(): array
    {
        $schedule = $this->recurrence->schedule($this->recurrenceAnchor());
        $from = $this->recurrencePreviewFrom();

        if ($schedule === null || $from === null) {
            return ['summary' => null, 'dates' => []];
        }

        $max = $this->recurrence->maxOccurrences();
        $remaining = $max === null ? null : $max - $this->recurrenceOccurrencesUsed();
        $today = CarbonImmutable::today()->toDateString();

        return [
            'summary' => $schedule->describe($max),
            'dates' => array_map(
                fn (CarbonImmutable $date): string => $date->translatedFormat('D j M Y'),
                $schedule->upcoming(max($from, $today), 4, $remaining),
            ),
        ];
    }

    /**
     * Turning "repeat" on starts from the task's date: its weekday, its day of
     * the month and its week of the month.
     */
    public function updated(string $property, mixed $value): void
    {
        if ($property !== 'recurrence.repeats') {
            return;
        }

        if ($value) {
            $this->recurrence->startOn($this->recurrenceAnchor());
            $this->recurrence->repeats = true;
        }

        $this->resetErrorBag('recurrence.repeats');
    }

    /**
     * Check the rule before saving the task: it needs a date to repeat from.
     * Returns false (with the error shown) when it cannot repeat.
     */
    protected function validateTaskRecurrence(): bool
    {
        if ($this->recurrenceAnchor() === null) {
            $this->addError('recurrence.repeats', 'Para repetir la tarea, indica su fecha de inicio o de término.');

            return false;
        }

        $this->recurrence->validatedRule($this->recurrenceAnchor());

        return true;
    }

    /**
     * Make a saved root task the first occurrence of a new series.
     */
    protected function startRecurrenceFrom(Task $task): TaskRecurrence
    {
        $anchor = ($task->starts_on ?? $task->ends_on)->format('Y-m-d');
        $template = SaveTaskRecurrence::templateFromTask($task);

        return app(SaveTaskRecurrence::class)->handle(
            $task->project,
            auth()->user(),
            $template,
            $this->recurrence->validatedRule($anchor, $template['duration_days']),
            firstOccurrence: $task,
        );
    }
}
