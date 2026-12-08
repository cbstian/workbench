<?php

namespace App\Enums;

/**
 * Which day of the month a monthly series falls on.
 */
enum MonthlyRecurrenceMode: string
{
    /** The same day number (31 becomes the last day of shorter months). */
    case DayOfMonth = 'day_of_month';

    /** The nth weekday, e.g. the first Monday or the last Friday. */
    case NthWeekday = 'nth_weekday';

    /** The last day of the month. */
    case LastDay = 'last_day';

    public function label(): string
    {
        return match ($this) {
            self::DayOfMonth => 'Un día del mes',
            self::NthWeekday => 'Un día de la semana',
            self::LastDay => 'El último día del mes',
        };
    }
}
