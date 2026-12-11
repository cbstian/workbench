<div data-task-panel x-data x-bind:data-open="$wire.show ? 'yes' : 'no'">
    @php($task = $this->task)
    @php($readonly = ! $this->canEdit)
    <x-slide id="task-panel" wire="show" size="xl"
             :title="$task ? 'Tarea' : 'Nueva tarea'.($this->project ? ' en '.$this->project->name : '')">
        @if ($this->project)
            @if ($task)
                <div class="mb-5 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-ink-muted"><x-ui.item-icon :value="$this->project->icon" class="align-[-0.125em]" /> {{ $this->project->name }}</span>
                    @if ($task->parent)
                        <span class="text-ink-muted">· Subtarea de
                            <button type="button" class="hover:text-ink hover:underline"
                                    x-on:click="$dispatch('task-panel-open', { task: @js($task->parent->uuid) })">«{{ $task->parent->name }}»</button>
                        </span>
                    @endif
                    @if ($task->completed_at)
                        <x-badge text="Cerrada" color="green" light round />
                    @endif
                    <x-app.copy-id :value="$task->uuid" of="de la tarea" text="Copiar ID" class="ml-auto" />
                    <a href="{{ route('tasks.show', $task) }}" wire:navigate
                       class="inline-flex items-center gap-1 text-ink-muted hover:text-ink hover:underline">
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

            <form id="task-panel-form" wire:submit="save" class="space-y-8">
                @include('livewire.tasks.partials.fields', [
                    'readonly' => $readonly,
                    'editorKey' => 'panel-'.$formVersion,
                ])

                @include('livewire.tasks.partials.recurrence-notice', ['taskSeries' => $this->taskRecurrence])

                @if ($this->canRepeat)
                    @include('livewire.tasks.partials.recurrence-fields', ['readonly' => $readonly])
                @endif

                @unless ($task)
                    <x-upload label="Adjuntos" wire:model="pendingUploads" multiple delete
                              placeholder="Adjuntar archivos…" tip="Hasta 10 archivos de 10 MB cada uno" />
                @endunless
            </form>

            @if ($task)
                <div class="mt-8">
                    <livewire:tasks.checklist :task="$task" wire:key="panel-checklist-{{ $task->id }}-{{ $formVersion }}" />
                </div>

                <div class="mt-8">
                    <livewire:tasks.attachments :task="$task" wire:key="panel-attachments-{{ $task->id }}-{{ $formVersion }}" />
                </div>

                <div class="mt-8">
                    <livewire:comments.conversations :commentable="$task" wire:key="panel-comments-{{ $task->id }}-{{ $formVersion }}" />
                </div>
            @endif
        @endif

        <x-slot:footer>
            <div class="flex w-full flex-wrap items-center justify-between gap-2">
                <div class="flex gap-2">
                    @if ($task && ! $readonly)
                        @can('delete', $task)
                            <x-button flat color="red" icon="trash" text="Eliminar" sm wire:click="confirmDelete" />
                        @endcan
                        <x-button flat color="secondary" :icon="$task->completed_at ? 'arrow-uturn-left' : 'check'"
                                  :text="$task->completed_at ? 'Reabrir' : 'Completar'" sm
                                  wire:click="toggleCompleted" loading="toggleCompleted" />
                    @endif
                </div>
                <div class="flex gap-2">
                    <x-button flat color="secondary" :text="$readonly ? 'Cerrar' : 'Cancelar'" sm wire:click="$set('show', false)" />
                    @unless ($readonly)
                        <x-button type="submit" form="task-panel-form" :text="$task ? 'Guardar cambios' : 'Crear tarea'" sm loading="save" />
                    @endunless
                </div>
            </div>
        </x-slot:footer>
    </x-slide>
</div>
