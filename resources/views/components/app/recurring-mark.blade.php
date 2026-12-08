{{--
    Small arrow icon after the name of a task created by a recurring series.

    Props:
    - task: the task (needs recurrence_id loaded).
--}}
@props(['task'])

@if ($task->recurrence_id)
    <x-icon icon="arrow-path" {{ $attributes->class('inline size-3.5 shrink-0 align-[-0.15em] text-ink-subtle') }}
            title="Tarea recurrente" aria-label="Tarea recurrente" />
@endif
