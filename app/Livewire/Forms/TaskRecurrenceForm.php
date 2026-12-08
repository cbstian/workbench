<?php

namespace App\Livewire\Forms;

use App\Enums\MonthlyRecurrenceMode;
use App\Enums\RecurrenceFrequency;
use App\Models\TaskRecurrence;
use App\Support\RecurrenceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Throwable;

/**
 * Repetition rule of a recurring task series: how often, on which days, when
 * it ends and how many days in advance each task is created.
 *
 * `starts_on` and `duration_days` are edited only on the series panel; a task
 * that starts a series takes them from its own dates.
 */
class TaskRecurrenceForm extends Form
{
    public bool $repeats = false;

    public string $frequency = 'weekly';

    public int|string|null $interval = 1;

    /**
     * ISO weekdays (1 = Monday) of a weekly series.
     *
     * @var list<int|string>
     */
    public array $weekdays = [];

    public string $monthly_mode = 'day_of_month';

    public int|string|null $month_day = null;

    public int|string|null $week_of_month = 1;

    public int|string|null $weekday = 1;

    /**
     * never, on_date or after_count.
     */
    public string $ends = 'never';

    public ?string $until_on = null;

    public int|string|null $max_occurrences = null;

    public int|string|null $lead_days = 0;

    public ?string $starts_on = null;

    public int|string|null $duration_days = 0;

    /**
     * Sensible defaults for a series that starts on $date: its weekday, its
     * day of the month and its week of the month.
     */
    public function startOn(?string $date): void
    {
        $this->reset();
        $day = $this->parse($date) ?? CarbonImmutable::today();

        $this->starts_on = $day->toDateString();
        $this->weekdays = [$day->isoWeekday()];
        $this->month_day = $day->day;
        $this->weekday = $day->isoWeekday();
        $this->week_of_month = min(4, intdiv($day->day - 1, 7) + 1);
    }

    public function setRecurrence(TaskRecurrence $recurrence): void
    {
        $this->reset();
        $this->repeats = true;
        $this->frequency = $recurrence->frequency->value;
        $this->interval = $recurrence->interval;
        $this->weekdays = $recurrence->weekdays ?? [];
        $this->monthly_mode = ($recurrence->monthly_mode ?? MonthlyRecurrenceMode::DayOfMonth)->value;
        $this->month_day = $recurrence->month_day ?? $recurrence->starts_on->day;
        $this->week_of_month = $recurrence->week_of_month ?? 1;
        $this->weekday = $recurrence->weekday ?? $recurrence->starts_on->isoWeekday();
        $this->ends = match (true) {
            $recurrence->max_occurrences !== null => 'after_count',
            $recurrence->until_on !== null => 'on_date',
            default => 'never',
        };
        $this->until_on = $recurrence->until_on?->format('Y-m-d');
        $this->max_occurrences = $recurrence->max_occurrences;
        $this->lead_days = $recurrence->lead_days;
        $this->starts_on = $recurrence->starts_on->format('Y-m-d');
        $this->duration_days = $recurrence->duration_days;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'frequency' => ['required', Rule::enum(RecurrenceFrequency::class)],
            'interval' => ['required', 'integer', 'between:1,365'],
            'weekdays' => [Rule::requiredIf($this->frequency === 'weekly'), 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'monthly_mode' => ['required', Rule::enum(MonthlyRecurrenceMode::class)],
            'month_day' => [Rule::requiredIf($this->isMonthly(MonthlyRecurrenceMode::DayOfMonth)), 'nullable', 'integer', 'between:1,31'],
            'week_of_month' => [Rule::requiredIf($this->isMonthly(MonthlyRecurrenceMode::NthWeekday)), 'nullable', 'integer', Rule::in([-1, 1, 2, 3, 4])],
            'weekday' => [Rule::requiredIf($this->isMonthly(MonthlyRecurrenceMode::NthWeekday)), 'nullable', 'integer', 'between:1,7'],
            'ends' => ['required', Rule::in(['never', 'on_date', 'after_count'])],
            'until_on' => [Rule::requiredIf($this->ends === 'on_date'), 'nullable', 'date', 'after_or_equal:starts_on'],
            'max_occurrences' => [Rule::requiredIf($this->ends === 'after_count'), 'nullable', 'integer', 'between:1,1000'],
            'lead_days' => ['required', 'integer', 'between:0,365'],
            'starts_on' => ['required', 'date'],
            'duration_days' => ['required', 'integer', 'between:0,365'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'frequency' => 'frecuencia',
            'interval' => 'intervalo',
            'weekdays' => 'días de la semana',
            'weekdays.*' => 'día de la semana',
            'monthly_mode' => 'día del mes',
            'month_day' => 'día del mes',
            'week_of_month' => 'semana del mes',
            'weekday' => 'día de la semana',
            'ends' => 'término',
            'until_on' => 'fecha de término de la repetición',
            'max_occurrences' => 'cantidad de repeticiones',
            'lead_days' => 'días de anticipación',
            'starts_on' => 'fecha de inicio de la serie',
            'duration_days' => 'duración',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'weekdays.required' => 'Elige al menos un día de la semana.',
            'until_on.after_or_equal' => 'La repetición no puede terminar antes de empezar.',
        ];
    }

    /**
     * Validate the rule for a series anchored on $startsOn lasting
     * $durationDays (from the task's own dates), or on the values of the form
     * when they are null.
     *
     * @return array{frequency: string, interval: int, weekdays: list<int>, monthly_mode: string|null, month_day: int|null, week_of_month: int|null, weekday: int|null, starts_on: string, until_on: string|null, max_occurrences: int|null, lead_days: int}
     */
    public function validatedRule(?string $startsOn = null, ?int $durationDays = null): array
    {
        if ($startsOn !== null) {
            $this->starts_on = $startsOn;
        }

        if ($durationDays !== null) {
            $this->duration_days = $durationDays;
        }

        $validated = $this->validate();
        $frequency = RecurrenceFrequency::from($validated['frequency']);
        $isMonthly = $frequency === RecurrenceFrequency::Monthly;
        $mode = MonthlyRecurrenceMode::from($validated['monthly_mode']);

        return [
            'frequency' => $frequency->value,
            'interval' => (int) $validated['interval'],
            'weekdays' => $frequency === RecurrenceFrequency::Weekly ? $this->weekdayList($validated['weekdays']) : [],
            'monthly_mode' => $isMonthly ? $mode->value : null,
            'month_day' => $isMonthly && $mode === MonthlyRecurrenceMode::DayOfMonth ? (int) $validated['month_day'] : null,
            'week_of_month' => $isMonthly && $mode === MonthlyRecurrenceMode::NthWeekday ? (int) $validated['week_of_month'] : null,
            'weekday' => $isMonthly && $mode === MonthlyRecurrenceMode::NthWeekday ? (int) $validated['weekday'] : null,
            'starts_on' => $validated['starts_on'],
            'until_on' => $validated['ends'] === 'on_date' ? $validated['until_on'] : null,
            'max_occurrences' => $validated['ends'] === 'after_count' ? (int) $validated['max_occurrences'] : null,
            'lead_days' => (int) $validated['lead_days'],
        ];
    }

    public function durationDays(): int
    {
        return max(0, (int) $this->duration_days);
    }

    /**
     * The rule as typed so far, or null while it is incomplete.
     */
    public function schedule(?string $startsOn = null): ?RecurrenceSchedule
    {
        $anchor = $this->parse($startsOn ?? $this->starts_on);
        $frequency = RecurrenceFrequency::tryFrom($this->frequency);

        if ($anchor === null || $frequency === null || (int) $this->interval < 1) {
            return null;
        }

        try {
            return new RecurrenceSchedule(
                frequency: $frequency,
                interval: min(365, (int) $this->interval),
                anchor: $anchor,
                weekdays: $this->weekdayList($this->weekdays),
                monthlyMode: MonthlyRecurrenceMode::tryFrom($this->monthly_mode) ?? MonthlyRecurrenceMode::DayOfMonth,
                monthDay: filled($this->month_day) ? max(1, min(31, (int) $this->month_day)) : null,
                weekOfMonth: in_array((int) $this->week_of_month, [-1, 1, 2, 3, 4], true) ? (int) $this->week_of_month : null,
                weekday: filled($this->weekday) ? max(1, min(7, (int) $this->weekday)) : null,
                until: $this->ends === 'on_date' ? $this->parse($this->until_on) : null,
            );
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Cap on occurrences while editing, or null without one.
     */
    public function maxOccurrences(): ?int
    {
        return $this->ends === 'after_count' && filled($this->max_occurrences) ? max(1, (int) $this->max_occurrences) : null;
    }

    private function isMonthly(MonthlyRecurrenceMode $mode): bool
    {
        return $this->frequency === RecurrenceFrequency::Monthly->value && $this->monthly_mode === $mode->value;
    }

    /**
     * @param  array<int, mixed>  $weekdays
     * @return list<int>
     */
    private function weekdayList(array $weekdays): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', $weekdays), fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);

        return $days;
    }

    private function parse(?string $date): ?CarbonImmutable
    {
        if (blank($date)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $date)?->startOfDay() ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
