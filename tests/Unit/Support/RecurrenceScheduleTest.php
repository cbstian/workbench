<?php

use App\Enums\MonthlyRecurrenceMode;
use App\Enums\RecurrenceFrequency;
use App\Support\RecurrenceSchedule;
use Carbon\CarbonImmutable;

/**
 * @param  list<CarbonImmutable>  $dates
 * @return list<string>
 */
function dates(array $dates): array
{
    return array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $dates);
}

function schedule(RecurrenceFrequency $frequency, string $anchor, int $interval = 1, mixed ...$options): RecurrenceSchedule
{
    return new RecurrenceSchedule($frequency, $interval, CarbonImmutable::parse($anchor), ...$options);
}

it('repeats every N days from the anchor', function () {
    $schedule = schedule(RecurrenceFrequency::Daily, '2026-12-01', 3);

    expect(dates($schedule->upcoming('2026-12-02', 3)))->toBe(['2026-12-04', '2026-12-07', '2026-12-10'])
        ->and(dates($schedule->upcoming('2026-11-01', 1)))->toBe(['2026-12-01']);
});

it('repeats every other week on the chosen weekdays', function () {
    // 2026-12-02 is a Wednesday.
    $schedule = schedule(RecurrenceFrequency::Weekly, '2026-12-02', 2, weekdays: [4, 1]);

    expect(dates($schedule->upcoming('2026-12-01', 4)))->toBe(['2026-12-03', '2026-12-14', '2026-12-17', '2026-12-28']);
});

it('falls on the last day when the month is shorter than the day number', function () {
    $schedule = schedule(RecurrenceFrequency::Monthly, '2027-01-31', monthDay: 31);

    expect(dates($schedule->upcoming('2027-01-01', 3)))->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

it('repeats on the nth and on the last weekday of the month', function () {
    $firstMonday = schedule(RecurrenceFrequency::Monthly, '2027-01-01', monthlyMode: MonthlyRecurrenceMode::NthWeekday, weekOfMonth: 1, weekday: 1);
    $lastFriday = schedule(RecurrenceFrequency::Monthly, '2027-01-01', 2, monthlyMode: MonthlyRecurrenceMode::NthWeekday, weekOfMonth: -1, weekday: 5);

    expect(dates($firstMonday->upcoming('2027-01-01', 3)))->toBe(['2027-01-04', '2027-02-01', '2027-03-01'])
        ->and(dates($lastFriday->upcoming('2027-01-01', 3)))->toBe(['2027-01-29', '2027-03-26', '2027-05-28']);
});

it('repeats on the last day of the month', function () {
    $schedule = schedule(RecurrenceFrequency::Monthly, '2028-01-15', monthlyMode: MonthlyRecurrenceMode::LastDay);

    expect(dates($schedule->upcoming('2028-01-15', 3)))->toBe(['2028-01-31', '2028-02-29', '2028-03-31']);
});

it('repeats yearly and moves 29 February to the 28th', function () {
    $schedule = schedule(RecurrenceFrequency::Yearly, '2028-02-29');

    expect(dates($schedule->upcoming('2028-03-01', 4)))->toBe(['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);
});

it('stops at the until date and at the remaining count', function () {
    $schedule = schedule(RecurrenceFrequency::Daily, '2026-12-01', until: CarbonImmutable::parse('2026-12-03'));

    expect(dates($schedule->upcoming('2026-12-01', 10)))->toBe(['2026-12-01', '2026-12-02', '2026-12-03'])
        ->and($schedule->nextAfter('2026-12-03'))->toBeNull()
        ->and(dates($schedule->upcoming('2026-12-01', 10, remaining: 2)))->toBe(['2026-12-01', '2026-12-02']);
});
