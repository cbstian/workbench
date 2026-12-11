{{--
    One task in a board cell: status color on the left edge, priority dot,
    and ‹ › when the task continues on the previous or next day. Closed tasks
    are dimmed; open tasks past their end date are marked overdue. A checklist
    shows its progress («2/5»).

    Clicking the task opens the task panel. The small status dot on the right
    (on hover or focus) opens the board's quick status menu
    (board/partials/status-menu) to change the status in place or copy the
    task id; it only shows when $statuses (the project's statuses as
    id/name/color) is not empty.

    Expects $task (with status, priority and parent loaded, and the
    checklist_total / checklist_done counts), $date (Y-m-d) and $statuses.
--}}
@php($from = ($task->starts_on ?? $task->ends_on)->toDateString())
@php($to = ($task->ends_on ?? $task->starts_on)->toDateString())
@php($closed = $task->completed_at !== null)
@php($overdue = ! $closed && $to < today()->toDateString())
@php($checklistTotal = (int) ($task->checklist_total ?? 0))
@php($checklistDone = (int) ($task->checklist_done ?? 0))
<div wire:key="task-{{ $task->id }}-{{ $date }}"
     @class([
         'group/task relative flex w-full items-stretch rounded border border-l-[3px] bg-surface leading-snug hover:bg-hover',
         'border-overdue text-overdue' => $overdue,
         'border-line text-ink' => ! $overdue && ! $closed,
         'border-line text-ink-muted' => $closed,
     ])
     @if ($task->status?->color) style="border-left-color: {{ $task->status->color }}" @endif>
    <button type="button"
            x-on:click.stop="$dispatch('task-panel-open', { task: @js($task->uuid) })"
            data-task="{{ $task->name }}" data-status="{{ $task->status?->name }}" data-overdue="{{ $overdue ? '1' : '0' }}"
            title="{{ $task->parent ? $task->parent->name.' › ' : '' }}{{ $task->name }} · {{ $task->status?->name }} · Prioridad {{ $task->priority?->name }}"
            @class(['flex min-w-0 flex-1 items-start gap-1 py-0.5 pr-1 pl-1 text-left', 'opacity-70' => $closed])>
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
            @if ($checklistTotal > 0)
                <span class="ml-0.5 inline-flex items-center gap-0.5 align-[-0.1em] text-[10px] text-ink-subtle tabular-nums no-underline"
                      data-checklist="{{ $checklistDone }}/{{ $checklistTotal }}" title="Lista de verificación: {{ $checklistDone }} de {{ $checklistTotal }}">
                    <x-icon icon="check-circle" class="size-3" />{{ $checklistDone }}/{{ $checklistTotal }}
                </span>
            @endif
        </span>
        @if ($to > $date)
            <span class="shrink-0 text-ink-subtle" aria-hidden="true">›</span>
        @endif
        <span class="sr-only">. Estado: {{ $task->status?->name }}. Prioridad: {{ $task->priority?->name }}.@if ($overdue) Vencida.@endif</span>
    </button>

    @if ($statuses !== [])
        <button type="button"
                x-on:click.stop="$dispatch('board-status-menu', { trigger: $el, task: @js($task->uuid), name: @js($task->name), current: {{ $task->status_id }}, statuses: @js($statuses) })"
                class="flex w-4 shrink-0 items-start justify-center pt-[5px] opacity-0 transition-opacity group-hover/task:opacity-100 focus-visible:opacity-100"
                title="Cambiar estado" aria-label="Cambiar estado de «{{ $task->name }}»" aria-haspopup="menu" data-status-menu="{{ $task->uuid }}">
            <span class="size-2 rounded-full border border-line-strong bg-ink-subtle"
                  @if ($task->status?->color) style="background-color: {{ $task->status->color }}" @endif aria-hidden="true"></span>
        </button>
    @endif
</div>
