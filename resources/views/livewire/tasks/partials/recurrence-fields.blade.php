{{--
    Fields of App\Livewire\Forms\TaskRecurrenceForm. Expects a component using
    App\Livewire\Concerns\WithTaskRecurrence. With $series the fields edit an
    existing series (its start and duration show, the "repeat" toggle does
    not); without it they turn the task being edited into a series.
--}}
@php($series = $series ?? false)
@php($readonly = $readonly ?? false)
@php($frequency = $this->recurrence->frequency)
@php($preview = $this->recurrencePreview)

<div class="space-y-4">
    @unless ($series)
        <x-toggle label="Repetir esta tarea" wire:model.live="recurrence.repeats" :disabled="$readonly" />
        <x-error property="recurrence.repeats" />
    @endunless

    @if ($series || $this->recurrence->repeats)
        <div class="space-y-4 rounded-lg border border-line bg-surface p-4" data-recurrence-fields>
            <x-ui.form-grid cols="2">
                <x-number label="Repetir cada *" wire:model.live.debounce.400ms="recurrence.interval" min="1" max="365" :readonly="$readonly" />
                <x-select.styled label="Unidad *" wire:model.live="recurrence.frequency" :options="$this->frequencyOptions" required :disabled="$readonly" />
            </x-ui.form-grid>

            @if ($frequency === 'weekly')
                <div>
                    <p class="mb-2 text-sm font-medium text-ink">Los días *</p>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                        @foreach ($this->weekdayOptions as $option)
                            <x-checkbox wire:model.live="recurrence.weekdays" value="{{ $option['value'] }}"
                                        id="recurrence-weekday-{{ $option['value'] }}-{{ $series ? 'series' : 'task' }}"
                                        :label="$option['label']" :disabled="$readonly" />
                        @endforeach
                    </div>
                    <x-error property="recurrence.weekdays" />
                </div>
            @endif

            @if ($frequency === 'monthly')
                <x-ui.form-grid cols="2">
                    <x-select.styled label="Cada mes, el *" wire:model.live="recurrence.monthly_mode" :options="$this->monthlyModeOptions" required :disabled="$readonly" />
                    @if ($this->recurrence->monthly_mode === 'day_of_month')
                        <x-number label="Día *" wire:model.live.debounce.400ms="recurrence.month_day" min="1" max="31" :readonly="$readonly"
                                  hint="En los meses más cortos, el último día." />
                    @elseif ($this->recurrence->monthly_mode === 'nth_weekday')
                        <div class="grid grid-cols-2 gap-2">
                            <x-select.styled label="Semana *" wire:model.live="recurrence.week_of_month" :options="$this->weekOfMonthOptions" required :disabled="$readonly" />
                            <x-select.styled label="Día *" wire:model.live="recurrence.weekday" :options="$this->weekdayOptions" required :disabled="$readonly" />
                        </div>
                    @endif
                </x-ui.form-grid>
            @endif

            <x-ui.form-grid cols="2">
                <x-select.styled label="Termina *" wire:model.live="recurrence.ends" :options="$this->recurrenceEndOptions" required :disabled="$readonly" />
                @if ($this->recurrence->ends === 'on_date')
                    <x-input label="Hasta *" type="date" wire:model.live="recurrence.until_on" :readonly="$readonly" />
                @elseif ($this->recurrence->ends === 'after_count')
                    <x-number label="Cantidad de veces *" wire:model.live.debounce.400ms="recurrence.max_occurrences" min="1" max="1000" :readonly="$readonly"
                              :hint="$series ? 'Cuenta las tareas ya creadas.' : 'Incluye esta tarea.'" />
                @endif
            </x-ui.form-grid>

            <x-ui.form-grid cols="2">
                @if ($series)
                    <x-input label="Desde *" type="date" wire:model.live="recurrence.starts_on" :readonly="$readonly"
                             hint="Fecha desde la que se cuentan las repeticiones." />
                    <x-number label="Duración (días)" wire:model="recurrence.duration_days" min="0" max="365" :readonly="$readonly"
                              hint="Días entre el inicio y el término de cada tarea." />
                @endif
                <x-number label="Crear con anticipación (días)" wire:model="recurrence.lead_days" min="0" max="365" :readonly="$readonly"
                          hint="0 crea cada tarea el mismo día en que empieza." />
            </x-ui.form-grid>

            <div class="rounded-md bg-hover px-3 py-2 text-sm" data-recurrence-preview>
                @if ($preview['summary'])
                    <p class="font-medium text-ink">
                        <x-icon icon="arrow-path" class="inline size-4 align-[-0.2em]" />
                        {{ $preview['summary'] }}
                    </p>
                    <p class="mt-0.5 text-ink-muted">
                        @if ($preview['dates'] === [])
                            No quedan repeticiones.
                        @else
                            Próximas: {{ implode(' · ', $preview['dates']) }}
                        @endif
                    </p>
                @else
                    <p class="text-ink-muted">{{ $series ? 'Indica desde cuándo se repite.' : 'Indica la fecha de inicio o de término de la tarea para ver las próximas fechas.' }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
