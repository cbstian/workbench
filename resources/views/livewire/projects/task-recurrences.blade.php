<div>
    <x-ui.form-section title="Tareas recurrentes" description="Tareas que se crean solas según una repetición. Se programan con «Repetir esta tarea» al crear o editar una tarea.">
        @if ($this->recurrences->isEmpty())
            <p class="text-sm text-ink-muted">Este proyecto aún no tiene tareas recurrentes.</p>
        @else
            <ul class="divide-y divide-line rounded-lg border border-line bg-surface">
                @foreach ($this->recurrences as $series)
                    <li wire:key="recurrence-{{ $series->id }}">
                        <button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left transition-colors hover:bg-hover"
                                x-on:click="$dispatch('recurrence-panel-open', { recurrence: {{ \Illuminate\Support\Js::from($series->uuid) }} })">
                            <x-icon icon="arrow-path" class="size-4 shrink-0 text-ink-subtle" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm text-ink">{{ $series->name }}</span>
                                <span class="block truncate text-xs text-ink-muted">{{ $series->schedule()->describe($series->max_occurrences) }}</span>
                            </span>
                            @if ($series->isPaused())
                                <x-badge text="Pausada" color="amber" light round />
                            @elseif ($series->isFinished())
                                <x-badge text="Terminada" color="secondary" light round />
                            @else
                                <span class="shrink-0 text-xs text-ink-muted">Próxima: {{ $series->next_occurrence_on->translatedFormat('j M Y') }}</span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.form-section>

    <livewire:tasks.recurrence-panel wire:key="settings-recurrence-panel" />
</div>
