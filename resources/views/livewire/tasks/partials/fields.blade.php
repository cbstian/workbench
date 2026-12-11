{{--
    Fields of App\Livewire\Forms\TaskForm. Expects a component using
    App\Livewire\Concerns\WithTaskOptions, an optional $readonly flag and an
    optional $editorKey that changes whenever the form loads another task: the
    editor ignores server re-renders, so a new key replaces it. $dates = false
    hides the start and end dates (template of a recurring series). An
    optional $checklistTask shows that task's checklist under the description;
    $pendingChecklist = true instead lists items for a task not yet created
    (the component's `pendingChecklist` property, saved with the task).
--}}
@php($readonly = $readonly ?? false)
@php($dates = $dates ?? true)
@php($editorKey = $editorKey ?? 'default')
@php($checklistTask = $checklistTask ?? null)
@php($pendingChecklist = $pendingChecklist ?? false)

<div class="space-y-5">
    <x-input label="Nombre *" wire:model="form.name" maxlength="255" :readonly="$readonly" />
    <x-editor label="Descripción" wire:model="form.description" markdown min-height="8rem" max-height="50vh"
              wire:key="task-description-{{ $editorKey }}-{{ $readonly ? 'ro' : 'rw' }}" :readonly="$readonly"
              :toolbar="['style', 'bold', 'italic', 'strikethrough', 'unordered-list', 'ordered-list', 'blockquote', 'code', 'code-block', 'link', 'hr', 'undo', 'redo', 'fullscreen']" />

    @if ($checklistTask)
        <livewire:tasks.checklist :task="$checklistTask" wire:key="checklist-{{ $checklistTask->id }}-{{ $editorKey }}" />
    @elseif ($pendingChecklist)
        @include('livewire.tasks.partials.pending-checklist', ['editorKey' => $editorKey])
    @endif

    <x-ui.form-grid cols="2">
        <x-select.styled label="Estado *" wire:model="form.status_id" :options="$this->statusOptions" required :disabled="$readonly" />
        <x-select.styled label="Prioridad *" wire:model="form.priority_id" :options="$this->priorityOptions" required :disabled="$readonly" />
        @if ($dates)
            <x-input label="Inicio" type="date" wire:model.blur="form.starts_on" :readonly="$readonly" />
            <x-input label="Término" type="date" wire:model.blur="form.ends_on" :readonly="$readonly" />
        @endif
    </x-ui.form-grid>

    <x-select.styled label="Asignados" wire:model="form.assignee_ids" :options="$this->assigneeOptions"
                     multiple searchable :disabled="$readonly"
                     hint="Integrantes del equipo del proyecto." />

    <x-select.styled label="Etiquetas" wire:model="form.label_ids" :options="$this->labelOptions"
                     multiple searchable :disabled="$readonly"
                     :hint="$this->labelOptions === [] ? 'Este proyecto aún no tiene etiquetas.' : null" />
</div>
