<?php

namespace App\Enums;

/**
 * How often a recurring task series repeats (each one, every `interval` units).
 */
enum RecurrenceFrequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    /**
     * Spanish name of the unit, for the "repeat every" select.
     */
    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Días',
            self::Weekly => 'Semanas',
            self::Monthly => 'Meses',
            self::Yearly => 'Años',
        };
    }

    /**
     * Spanish unit for a count, e.g. "cada 2 semanas".
     */
    public function unit(int $count): string
    {
        return match ($this) {
            self::Daily => $count === 1 ? 'día' : 'días',
            self::Weekly => $count === 1 ? 'semana' : 'semanas',
            self::Monthly => $count === 1 ? 'mes' : 'meses',
            self::Yearly => $count === 1 ? 'año' : 'años',
        };
    }
}
