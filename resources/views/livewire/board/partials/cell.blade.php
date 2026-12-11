{{--
    A day cell: the tasks whose dates cover the day. Clicking the empty area
    (or +) opens the task panel with that day as start and end.

    Expects $project, $date, $tasks, $idle, $canCreate and $statuses (the
    project's statuses for the quick status menu; empty hides it). Alpine scope comes
    from the table, so the cell carries no state of its own.
--}}
@php($isToday = $date === today()->toDateString())
<td @class([
        'relative border-b border-r p-1 align-top group-hover:bg-linear-to-b group-hover:from-hover group-hover:to-hover',
        'border-today-line' => $isToday,
        'border-line' => ! $isToday,
        'bg-today' => $isToday && ! $project->isPaused(),
        'bg-canvas' => ! $isToday || $project->isPaused(),
        'cursor-copy' => $canCreate,
    ])
    @if ($canCreate)
        x-on:click="if ($event.target === $el || $event.target.dataset.cellBody !== undefined) $dispatch('task-panel-create', { project: @js($project->uuid), date: @js($date) })"
    @endif
    data-date="{{ $date }}" data-idle="{{ $idle ? '1' : '0' }}">
    @if ($idle)
        <span class="absolute top-1 right-1 z-[1] size-1 rounded-full bg-ink-subtle" title="Sin tareas abiertas este día">
            <span class="sr-only">Sin tareas abiertas este día</span>
        </span>
    @endif

    <div data-cell-body @class([
        'relative flex min-h-8 flex-col gap-1',
        'opacity-50 transition-opacity group-hover:opacity-100 focus-within:opacity-100' => $project->isPaused(),
    ])>
        @foreach ($tasks as $task)
            @include('livewire.board.partials.task', ['task' => $task, 'date' => $date, 'statuses' => $statuses])
        @endforeach

        @if ($canCreate)
            <button type="button"
                    x-on:click.stop="$dispatch('task-panel-create', { project: @js($project->uuid), date: @js($date) })"
                    class="self-start rounded px-1 text-ink-subtle opacity-0 hover:bg-hover hover:text-ink focus:opacity-100 group-hover:opacity-100">
                <span class="sr-only">Nueva tarea en {{ $project->name }} el {{ $date }}</span>
                <span aria-hidden="true">+</span>
            </button>
        @endif
    </div>
</td>
