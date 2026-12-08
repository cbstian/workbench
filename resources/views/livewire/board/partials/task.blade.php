{{--
    One task in a board cell: status color on the left edge, priority dot,
    and ‹ › when the task continues on the previous or next day. Closed tasks
    are dimmed; open tasks past their end date are marked overdue.

    Expects $task (with status, priority and parent loaded) and $date (Y-m-d).
--}}
@php($from = ($task->starts_on ?? $task->ends_on)->toDateString())
@php($to = ($task->ends_on ?? $task->starts_on)->toDateString())
@php($closed = $task->completed_at !== null)
@php($overdue = ! $closed && $to < today()->toDateString())
<button type="button" wire:key="task-{{ $task->id }}-{{ $date }}"
        x-on:click.stop="$dispatch('task-panel-open', { task: @js($task->uuid) })"
        data-task="{{ $task->name }}" data-status="{{ $task->status?->name }}" data-overdue="{{ $overdue ? '1' : '0' }}"
        title="{{ $task->parent ? $task->parent->name.' › ' : '' }}{{ $task->name }} · {{ $task->status?->name }} · Prioridad {{ $task->priority?->name }}"
        @class([
            'flex w-full items-start gap-1 rounded border border-l-[3px] bg-surface py-0.5 pr-1 pl-1 text-left leading-snug hover:bg-hover',
            'border-overdue text-overdue' => $overdue,
            'border-line text-ink' => ! $overdue && ! $closed,
            'border-line text-ink-muted opacity-70' => $closed,
        ])
        @if ($task->status?->color) style="border-left-color: {{ $task->status->color }}" @endif>
    @if ($from < $date)
        <span class="shrink-0 text-ink-subtle" aria-hidden="true">‹</span>
    @endif
    <span class="mt-[5px] size-1.5 shrink-0 rounded-full bg-ink-subtle"
          @if ($task->priority?->color) style="background-color: {{ $task->priority->color }}" @endif aria-hidden="true"></span>
    @if ($closed)
        <x-icon icon="check" class="mt-0.5 size-3 shrink-0" />
    @endif
    <span @class(['min-w-0 flex-1 break-words', 'line-through' => $closed])>
        @if ($task->parent)
            <span class="text-ink-subtle">↳</span>
        @endif
        {{ $task->name }}
        <x-app.recurring-mark :task="$task" />
    </span>
    @if ($to > $date)
        <span class="shrink-0 text-ink-subtle" aria-hidden="true">›</span>
    @endif
    <span class="sr-only">. Estado: {{ $task->status?->name }}. Prioridad: {{ $task->priority?->name }}.@if ($overdue) Vencida.@endif</span>
</button>
