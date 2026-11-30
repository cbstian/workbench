<div id="board-task-modal">
    @php($task = $this->task)
    @php($readonly = ! $this->canEdit)
    <x-modal wire="open" size="3xl" z-index="z-60" scrollable center="md"
             :title="$task ? 'Tarea' : 'Nueva tarea'.($this->project ? ' en '.$this->project->name : '')">
        @if ($this->project)
            @if ($task)
                <div class="mb-5 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-ink-muted">{{ $this->project->icon }} {{ $this->project->name }}</span>
                    @if ($task->parent)
                        <span class="text-ink-muted">· Subtarea de «{{ $task->parent->name }}»</span>
                    @endif
                    @if ($task->completed_at)
                        <x-badge text="Cerrada" color="green" light round />
                    @endif
                    <a href="{{ route('tasks.show', $task) }}" wire:navigate
                       class="ml-auto inline-flex items-center gap-1 text-ink-muted hover:text-ink hover:underline">
                        Abrir página completa
                        <x-icon icon="arrow-top-right-on-square" class="size-4" />
                    </a>
                </div>

                @if ($readonly)
                    <div class="mb-5 flex items-start gap-2 rounded-md border border-line bg-hover px-3 py-2 text-sm text-ink-muted">
                        <x-icon icon="lock-closed" class="mt-0.5 size-4 shrink-0" />
                        Puedes ver esta tarea, pero solo la editan los admins del proyecto y quienes la tienen asignada.
                    </div>
                @endif
            @endif

            <form id="board-task-form" wire:submit="save">
                @include('livewire.tasks.partials.fields', [
                    'readonly' => $readonly,
                    'editorKey' => 'board-'.$formVersion,
                ])
            </form>
        @endif

        <x-slot:footer between>
            <div class="flex gap-2">
                @if ($task && ! $readonly)
                    <x-button flat color="red" icon="trash" text="Eliminar" sm wire:click="confirmDelete" />
                    <x-button flat color="secondary" :icon="$task->completed_at ? 'arrow-uturn-left' : 'check'"
                              :text="$task->completed_at ? 'Reabrir' : 'Completar'" sm
                              wire:click="toggleCompleted" loading="toggleCompleted" />
                @endif
            </div>
            <div class="flex gap-2">
                <x-button flat color="secondary" :text="$readonly ? 'Cerrar' : 'Cancelar'" sm wire:click="$set('open', false)" />
                @unless ($readonly)
                    <x-button type="submit" form="board-task-form" :text="$task ? 'Guardar cambios' : 'Crear tarea'" sm loading="save" />
                @endunless
            </div>
        </x-slot:footer>
    </x-modal>
</div>
