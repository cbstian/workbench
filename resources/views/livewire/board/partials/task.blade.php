{{--
    One task in a board cell: status color on the whole outline (open tasks)
    or on the left edge only (closed tasks), priority dot, and ‹ › when the
    task continues on the previous or next day. Closed tasks are dimmed; open tasks past their end date are marked overdue. A checklist
    shows its progress («2/5»).

    Clicking the task opens the task panel. The small status dot on the right
    (on hover or focus) opens the board's quick status menu
    (board/partials/status-menu) to change the status in place or copy the
    task id; the checklist icon beside it opens the quick checklist menu
    (board/partials/checklist-menu) to tick and add items. Both only show when
    $statuses (the project's statuses as id/name/color) is not empty, that
    is, where the user may edit tasks.

    Expects $task (with status, priority, parent and checklistItems loaded),
    $date (Y-m-d) and $statuses.
--}}
@php($from = ($task->starts_on ?? $task->ends_on)->toDateString())
@php($to = ($task->ends_on ?? $task->starts_on)->toDateString())
@php($closed = $task->completed_at !== null)
@php($overdue = ! $closed && $to < today()->toDateString())
@php($checklistTotal = $task->checklistItems->count())
@php($checklistDone = $task->checklistItems->filter->isDone()->count())
<div wire:key="task-{{ $task->id }}-{{ $date }}"
     @class([
         'group/task relative flex w-full items-stretch rounded bg-surface leading-snug hover:bg-hover',
         'border-2' => ! $closed,
         'border border-l-[3px] border-line text-ink-muted' => $closed,
         'border-overdue text-overdue' => $overdue,
         'border-line text-ink' => ! $overdue && ! $closed,
     ])
     @if ($task->status?->color) style="{{ $closed ? 'border-left-color' : 'border-color' }}: {{ $task->status->color }}" @endif>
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
        {{-- Floats over the top-right corner on hover or focus, so it takes no width from the name. --}}
        <div class="absolute top-0 right-0 z-[1] flex items-center gap-0.5 rounded-bl rounded-tr border-b border-l border-line bg-surface px-0.5 py-0.5 opacity-0 shadow-sm transition-opacity group-hover/task:opacity-100 focus-within:opacity-100">
            <button type="button"
                    x-on:click.stop="$dispatch('board-checklist-menu', { trigger: $el, task: @js($task->uuid), name: @js($task->name), items: @js(\App\Livewire\Board\Index::checklistPayload($task->checklistItems)) })"
                    class="flex size-4 items-center justify-center rounded text-ink-subtle hover:bg-hover hover:text-ink"
                    title="Lista de verificación" aria-label="Lista de verificación de «{{ $task->name }}»" aria-haspopup="dialog" data-checklist-menu="{{ $task->uuid }}">
                <x-icon icon="list-bullet" class="size-3.5" />
            </button>
            <button type="button"
                    x-on:click.stop="$dispatch('board-status-menu', { trigger: $el, task: @js($task->uuid), name: @js($task->name), current: {{ $task->status_id }}, statuses: @js($statuses) })"
                    class="flex size-4 items-center justify-center rounded hover:bg-hover"
                    title="Cambiar estado" aria-label="Cambiar estado de «{{ $task->name }}»" aria-haspopup="menu" data-status-menu="{{ $task->uuid }}">
                <span class="size-2 rounded-full border border-line-strong bg-ink-subtle"
                      @if ($task->status?->color) style="background-color: {{ $task->status->color }}" @endif aria-hidden="true"></span>
            </button>
        </div>
    @endif
</div>
