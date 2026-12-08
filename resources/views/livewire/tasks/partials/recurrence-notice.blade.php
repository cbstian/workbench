{{--
    Notice on a task created by a recurring series: its rule, its next date
    and a button that opens the series panel (Tasks\RecurrencePanel), which
    the page must include. Expects $taskSeries (TaskRecurrence|null).
--}}
@if ($taskSeries)
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border border-line bg-hover px-3 py-2 text-sm" data-recurrence-notice>
        <x-icon icon="arrow-path" class="size-4 shrink-0 text-ink-muted" />
        <div class="min-w-0 flex-1">
            <p class="text-ink">{{ $taskSeries->schedule()->describe($taskSeries->max_occurrences) }}</p>
            <p class="text-ink-muted">
                @if ($taskSeries->isPaused())
                    Repetición pausada.
                @elseif ($taskSeries->isFinished())
                    La repetición terminó.
                @else
                    Próxima: {{ $taskSeries->next_occurrence_on->translatedFormat('D j M Y') }}.
                @endif
                Los cambios a esta tarea no cambian las próximas.
            </p>
        </div>
        @can('update', $taskSeries)
            <x-button flat color="secondary" icon="pencil-square" text="Editar repetición" sm
                      x-on:click="$dispatch('recurrence-panel-open', { recurrence: {{ \Illuminate\Support\Js::from($taskSeries->uuid) }} })" />
        @endcan
    </div>
@endif
