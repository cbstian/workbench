<?php

namespace App\Livewire\Tasks;

use App\Actions\Tasks\SaveTaskRecurrence;
use App\Livewire\Concerns\WithTaskOptions;
use App\Livewire\Concerns\WithTaskRecurrence;
use App\Livewire\Forms\TaskForm;
use App\Livewire\Forms\TaskRecurrenceForm;
use App\Models\Project;
use App\Models\TaskRecurrence;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Side panel to change a recurring task series: the template of its tasks
 * (data, assignees, labels and subtasks) and its rule. Changes apply only to
 * the tasks still to come; the ones already created stay as they are.
 *
 * Open it with the browser event `recurrence-panel-open` ({ recurrence }).
 * After a change it dispatches `tasks-changed` and `recurrences-changed`.
 */
class RecurrencePanel extends Component
{
    use Interactions, WithTaskOptions, WithTaskRecurrence;

    public TaskForm $form;

    public TaskRecurrenceForm $recurrence;

    /**
     * Subtask names of the template, one per line.
     */
    public string $subtasks = '';

    public bool $show = false;

    #[Locked]
    public ?int $recurrenceId = null;

    /**
     * Bumped on every opening, so the description editor is replaced.
     */
    #[Locked]
    public int $formVersion = 0;

    #[On('recurrence-panel-open')]
    public function edit(string $recurrence): void
    {
        $series = TaskRecurrence::query()->where('uuid', $recurrence)->firstOrFail();
        $this->authorize('update', $series);

        $this->form->setTemplate($series);
        $this->recurrence->setRecurrence($series);
        $this->subtasks = implode("\n", $series->subtask_names ?? []);

        $this->form->resetValidation();
        $this->recurrence->resetValidation();
        $this->resetValidation();
        $this->recurrenceId = $series->id;
        $this->formVersion++;
        unset($this->series, $this->statusOptions, $this->priorityOptions, $this->assigneeOptions, $this->labelOptions, $this->recurrencePreview);

        $this->show = true;
    }

    #[Computed]
    public function series(): ?TaskRecurrence
    {
        return $this->recurrenceId === null ? null : TaskRecurrence::query()->with('project')->find($this->recurrenceId);
    }

    public function save(): void
    {
        $series = $this->series ?? abort(404);
        $this->authorize('update', $series);

        $template = $this->form->validatedTemplate();
        $validated = $this->validate(
            ['subtasks' => ['nullable', 'string', 'max:5000']],
            attributes: ['subtasks' => 'subtareas'],
        );
        $rule = $this->recurrence->validatedRule();

        app(SaveTaskRecurrence::class)->handle($series->project, auth()->user(), [
            ...$template,
            'subtask_names' => $this->subtaskNames($validated['subtasks'] ?? ''),
            'duration_days' => $this->recurrence->durationDays(),
        ], $rule, $series);

        $this->finish('Repetición guardada', 'Los cambios aplican desde la próxima tarea.');
    }

    public function togglePaused(): void
    {
        $series = $this->series ?? abort(404);
        $this->authorize('update', $series);

        $paused = $series->isPaused();
        $paused
            ? app(SaveTaskRecurrence::class)->resume($series, auth()->user())
            : app(SaveTaskRecurrence::class)->pause($series, auth()->user());

        $this->finish($paused ? 'Repetición reanudada' : 'Repetición pausada', $paused ? 'Las fechas que pasaron mientras estaba pausada no se crean.' : null);
    }

    public function confirmDelete(): void
    {
        $series = $this->series ?? abort(404);
        $this->authorize('delete', $series);

        $this->dialog()
            ->question('¿Dejar de repetir «'.e($series->name).'»?', 'La serie va a la papelera. Las tareas ya creadas se mantienen.')
            ->confirm('Dejar de repetir', 'delete')
            ->cancel('Cancelar')
            ->send();
    }

    public function delete(): void
    {
        $series = $this->series ?? abort(404);
        $this->authorize('delete', $series);

        app(SaveTaskRecurrence::class)->delete($series, auth()->user());

        $this->finish('Repetición eliminada', 'Las tareas ya creadas se mantienen.');
    }

    public function render(): View
    {
        return view('livewire.tasks.recurrence-panel');
    }

    protected function taskOptionsProject(): Project
    {
        return $this->series?->project ?? abort(404);
    }

    protected function recurrenceAnchor(): ?string
    {
        return $this->recurrence->starts_on ?: null;
    }

    /**
     * The preview lists the dates still to come: after the last task created
     * and not before today.
     */
    protected function recurrencePreviewFrom(): ?string
    {
        $last = $this->series?->last_occurrence_on;

        return $last === null ? CarbonImmutable::today()->toDateString() : CarbonImmutable::parse($last->format('Y-m-d'))->addDay()->toDateString();
    }

    protected function recurrenceOccurrencesUsed(): int
    {
        return $this->series?->occurrences_count ?? 0;
    }

    /**
     * @return list<string>
     */
    private function subtaskNames(string $text): array
    {
        return collect(preg_split('/\R/', $text) ?: [])
            ->map(fn (string $line): string => mb_substr(trim($line), 0, 255))
            ->filter()
            ->unique()
            ->take(50)
            ->values()
            ->all();
    }

    private function finish(string $title, ?string $description = null): void
    {
        $this->show = false;
        $this->dispatch('tasks-changed');
        $this->dispatch('recurrences-changed');
        $this->toast()->success($title, $description)->send();
    }
}
