<?php

namespace App\Support;

use App\Enums\MonthlyRecurrenceMode;
use App\Enums\RecurrenceFrequency;
use App\Models\TaskRecurrence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Dates of a recurring series: every `interval` days, weeks (on some
 * weekdays), months (on a day number, the nth weekday or the last day) or
 * years, counted from the anchor date and never after the until date.
 *
 * A day number missing from a month (31, or 29 February) falls on the last
 * day of that month. The cap on the number of occurrences is applied by the
 * caller, which knows how many were created.
 */
final readonly class RecurrenceSchedule
{
    /**
     * Spanish weekday names in plural, by ISO number (1 = Monday).
     *
     * @var array<int, string>
     */
    private const array WEEKDAYS = [
        1 => 'lunes',
        2 => 'martes',
        3 => 'miércoles',
        4 => 'jueves',
        5 => 'viernes',
        6 => 'sábados',
        7 => 'domingos',
    ];

    /**
     * Spanish weekday names in singular, by ISO number.
     *
     * @var array<int, string>
     */
    private const array WEEKDAY = [
        1 => 'lunes',
        2 => 'martes',
        3 => 'miércoles',
        4 => 'jueves',
        5 => 'viernes',
        6 => 'sábado',
        7 => 'domingo',
    ];

    /**
     * @var array<int, string>
     */
    private const array ORDINALS = [
        1 => 'primer',
        2 => 'segundo',
        3 => 'tercer',
        4 => 'cuarto',
        -1 => 'último',
    ];

    /**
     * @var list<int>
     */
    public array $weekdays;

    /**
     * @param  list<int>  $weekdays  ISO weekdays (weekly); the anchor's weekday when empty
     */
    public function __construct(
        public RecurrenceFrequency $frequency,
        public int $interval,
        public CarbonImmutable $anchor,
        array $weekdays = [],
        public MonthlyRecurrenceMode $monthlyMode = MonthlyRecurrenceMode::DayOfMonth,
        public ?int $monthDay = null,
        public ?int $weekOfMonth = null,
        public ?int $weekday = null,
        public ?CarbonImmutable $until = null,
    ) {
        $weekdays = array_values(array_unique(array_filter(array_map('intval', $weekdays), fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($weekdays);

        $this->weekdays = $weekdays === [] ? [$anchor->isoWeekday()] : $weekdays;
    }

    public static function fromRecurrence(TaskRecurrence $recurrence): self
    {
        return new self(
            frequency: $recurrence->frequency,
            interval: max(1, $recurrence->interval),
            anchor: self::day($recurrence->starts_on),
            weekdays: $recurrence->weekdays ?? [],
            monthlyMode: $recurrence->monthly_mode ?? MonthlyRecurrenceMode::DayOfMonth,
            monthDay: $recurrence->month_day,
            weekOfMonth: $recurrence->week_of_month,
            weekday: $recurrence->weekday,
            until: $recurrence->until_on === null ? null : self::day($recurrence->until_on),
        );
    }

    /**
     * First occurrence on $date or later, or null when the series ends before.
     */
    public function firstOnOrAfter(DateTimeInterface|string $date): ?CarbonImmutable
    {
        $from = self::day($date);
        $from = $from->lessThan($this->anchor) ? $this->anchor : $from;

        $candidate = match ($this->frequency) {
            RecurrenceFrequency::Daily => $this->nextDaily($from),
            RecurrenceFrequency::Weekly => $this->nextWeekly($from),
            RecurrenceFrequency::Monthly => $this->nextByPeriod($from, 'month'),
            RecurrenceFrequency::Yearly => $this->nextByPeriod($from, 'year'),
        };

        return $this->until !== null && $candidate->greaterThan($this->until) ? null : $candidate;
    }

    /**
     * First occurrence strictly after $date.
     */
    public function nextAfter(DateTimeInterface|string $date): ?CarbonImmutable
    {
        return $this->firstOnOrAfter(self::day($date)->addDay());
    }

    /**
     * The next $count occurrences from $date on, capped by $remaining.
     *
     * @return list<CarbonImmutable>
     */
    public function upcoming(DateTimeInterface|string $date, int $count, ?int $remaining = null): array
    {
        $count = $remaining === null ? $count : min($count, max(0, $remaining));
        $dates = [];
        $next = $this->firstOnOrAfter($date);

        while ($next !== null && count($dates) < $count) {
            $dates[] = $next;
            $next = $this->nextAfter($next);
        }

        return $dates;
    }

    /**
     * The rule in Spanish, e.g. "Cada 2 semanas los lunes y jueves".
     */
    public function describe(?int $maxOccurrences = null): string
    {
        $every = $this->interval === 1
            ? match ($this->frequency) {
                RecurrenceFrequency::Daily => 'Cada día',
                RecurrenceFrequency::Weekly => 'Cada semana',
                RecurrenceFrequency::Monthly => 'Cada mes',
                RecurrenceFrequency::Yearly => 'Cada año',
            }
        : "Cada {$this->interval} {$this->frequency->unit($this->interval)}";

        $when = match ($this->frequency) {
            RecurrenceFrequency::Daily => '',
            RecurrenceFrequency::Weekly => ' los '.collect($this->weekdays)->map(fn (int $day): string => self::WEEKDAYS[$day])->join(', ', ' y '),
            RecurrenceFrequency::Monthly => match ($this->monthlyMode) {
                MonthlyRecurrenceMode::DayOfMonth => ' el día '.$this->dayNumber(),
                MonthlyRecurrenceMode::NthWeekday => ' el '.self::ORDINALS[$this->nthWeek()].' '.self::WEEKDAY[$this->nthWeekday()],
                MonthlyRecurrenceMode::LastDay => ' el último día',
            },
            RecurrenceFrequency::Yearly => ' el '.$this->anchor->translatedFormat('j \d\e F'),
        };

        $end = match (true) {
            $maxOccurrences !== null => ', '.$maxOccurrences.($maxOccurrences === 1 ? ' vez' : ' veces'),
            $this->until !== null => ', hasta el '.$this->until->translatedFormat('j M Y'),
            default => '',
        };

        return $every.$when.$end;
    }

    private function nextDaily(CarbonImmutable $from): CarbonImmutable
    {
        $days = (int) $this->anchor->diffInDays($from);
        $steps = intdiv($days + $this->interval - 1, $this->interval);

        return $this->anchor->addDays($steps * $this->interval);
    }

    private function nextWeekly(CarbonImmutable $from): CarbonImmutable
    {
        $anchorWeek = $this->anchor->startOfWeek(CarbonInterface::MONDAY);
        $weeks = intdiv((int) $anchorWeek->diffInDays($from->startOfWeek(CarbonInterface::MONDAY)), 7);
        $week = intdiv($weeks + $this->interval - 1, $this->interval) * $this->interval;

        while (true) {
            $weekStart = $anchorWeek->addWeeks($week);

            foreach ($this->weekdays as $day) {
                $candidate = $weekStart->addDays($day - 1);

                if ($candidate->greaterThanOrEqualTo($from)) {
                    return $candidate;
                }
            }

            $week += $this->interval;
        }
    }

    /**
     * Monthly and yearly rules: find the period of $from (rounded up to the
     * interval) and step one interval when its date already passed.
     *
     * @param  'month'|'year'  $unit
     */
    private function nextByPeriod(CarbonImmutable $from, string $unit): CarbonImmutable
    {
        $anchorPeriod = $this->anchor->startOfMonth();
        $elapsed = $unit === 'month'
            ? ($from->year - $anchorPeriod->year) * 12 + $from->month - $anchorPeriod->month
            : $from->year - $anchorPeriod->year;
        $period = intdiv(max(0, $elapsed) + $this->interval - 1, $this->interval) * $this->interval;

        while (true) {
            $month = $unit === 'month' ? $anchorPeriod->addMonthsNoOverflow($period) : $anchorPeriod->addYearsNoOverflow($period);
            $candidate = $unit === 'month' ? $this->dayInMonth($month) : $this->clampedDay($month, $this->anchor->day);

            if ($candidate->greaterThanOrEqualTo($from)) {
                return $candidate;
            }

            $period += $this->interval;
        }
    }

    private function dayInMonth(CarbonImmutable $month): CarbonImmutable
    {
        return match ($this->monthlyMode) {
            MonthlyRecurrenceMode::DayOfMonth => $this->clampedDay($month, $this->dayNumber()),
            MonthlyRecurrenceMode::LastDay => $month->endOfMonth()->startOfDay(),
            MonthlyRecurrenceMode::NthWeekday => $this->nthWeekdayOf($month),
        };
    }

    private function nthWeekdayOf(CarbonImmutable $month): CarbonImmutable
    {
        $weekday = $this->nthWeekday();

        if ($this->nthWeek() === -1) {
            $last = $month->endOfMonth()->startOfDay();

            return $last->subDays(($last->isoWeekday() - $weekday + 7) % 7);
        }

        $first = $month->startOfMonth();

        return $first->addDays(($weekday - $first->isoWeekday() + 7) % 7)->addWeeks($this->nthWeek() - 1);
    }

    private function clampedDay(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->startOfMonth()->addDays(min($day, $month->daysInMonth) - 1);
    }

    private function dayNumber(): int
    {
        return $this->monthDay ?? $this->anchor->day;
    }

    private function nthWeek(): int
    {
        return $this->weekOfMonth ?? min(4, intdiv($this->anchor->day - 1, 7) + 1);
    }

    private function nthWeekday(): int
    {
        return $this->weekday ?? $this->anchor->isoWeekday();
    }

    private static function day(DateTimeInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date)->startOfDay();
    }
}
