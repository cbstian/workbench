<?php

namespace App\Enums;

/**
 * Overall state of a project, derived from its pause, due date and tasks.
 *
 * Projects have no stored state: see Project::state().
 */
enum ProjectState: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Overdue = 'overdue';
    case Completed = 'completed';
    case Empty = 'empty';

    /**
     * Spanish label shown in the projects list.
     */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'En curso',
            self::Paused => 'Pausado',
            self::Overdue => 'Vencido',
            self::Completed => 'Completado',
            self::Empty => 'Sin tareas',
        };
    }

    /**
     * TallStackUI badge color.
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::Active => 'primary',
            self::Paused => 'amber',
            self::Overdue => 'red',
            self::Completed => 'green',
            self::Empty => 'secondary',
        };
    }
}
