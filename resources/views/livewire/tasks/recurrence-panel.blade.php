<div data-recurrence-panel>
    @php($series = $this->series)
    <x-slide id="recurrence-panel" wire="show" size="xl" title="Tarea recurrente">
        @if ($series)
            <div class="mb-5 space-y-1 text-sm">
                <p class="text-ink-muted"><x-ui.item-icon :value="$series->project->icon" class="align-[-0.125em]" /> {{ $series->project->name }}</p>
                <p class="text-ink-muted">
                    {{ $series->occurrences_count === 1 ? '1 tarea creada' : $series->occurrences_count.' tareas creadas' }}
                    ·
                    @if ($series->isPaused())
                        <x-badge text="Pausada" color="amber" light round />
                    @elseif ($series->isFinished())
                        terminó
                    @else
                        próxima el {{ $series->next_occurrence_on->translatedFormat('D j M Y') }}
                    @endif
                </p>
                <p class="text-ink-subtle">Los cambios aplican a las próximas tareas; las ya creadas no cambian.</p>
            </div>

            <form id="recurrence-panel-form" wire:submit="save" class="space-y-8">
                <section class="space-y-3">
                    <h3 class="text-sm font-semibold text-ink">Repetición</h3>
                    @include('livewire.tasks.partials.recurrence-fields', ['series' => true])
                </section>

                <section class="space-y-3">
                    <h3 class="text-sm font-semibold text-ink">Cada tarea</h3>
                    <div class="space-y-5">
                        @include('livewire.tasks.partials.fields', [
                            'dates' => false,
                            'editorKey' => 'recurrence-'.$formVersion,
                        ])

                        <x-textarea label="Subtareas" wire:model="subtasks" rows="4"
                                    hint="Una por línea. Se crean dentro de cada tarea." />
                    </div>
                </section>
            </form>
        @endif

        <x-slot:footer>
            <div class="flex w-full flex-wrap items-center justify-between gap-2">
                <div class="flex gap-2">
                    @if ($series)
                        <x-button flat color="red" icon="trash" text="Dejar de repetir" sm wire:click="confirmDelete" />
                        <x-button flat color="secondary" :icon="$series->isPaused() ? 'play' : 'pause'"
                                  :text="$series->isPaused() ? 'Reanudar' : 'Pausar'" sm
                                  wire:click="togglePaused" loading="togglePaused" />
                    @endif
                </div>
                <div class="flex gap-2">
                    <x-button flat color="secondary" text="Cancelar" sm wire:click="$set('show', false)" />
                    <x-button type="submit" form="recurrence-panel-form" text="Guardar repetición" sm loading="save" />
                </div>
            </div>
        </x-slot:footer>
    </x-slide>
</div>
