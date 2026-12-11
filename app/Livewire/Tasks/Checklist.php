<?php

namespace App\Livewire\Tasks;

use App\Actions\Tasks\ManageTaskChecklist;
use App\Models\Task;
use App\Models\TaskChecklistItem;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Checklist of a task: short items ticked one by one, shown in the task panel
 * and on the task page. Whoever may edit the task adds, ticks, renames,
 * removes and reorders items; everyone else reads them.
 *
 * Every change dispatches `tasks-changed`, so the board and the task lists
 * refresh their progress.
 */
class Checklist extends Component
{
    public const int MAX_ITEMS = 100;

    #[Locked]
    public Task $task;

    public string $newItem = '';

    public function mount(): void
    {
        $this->authorize('view', $this->task);
    }

    /**
     * @return Collection<int, TaskChecklistItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->task->checklistItems()->get();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return auth()->user()->can('update', $this->task);
    }

    public function add(): void
    {
        $this->authorize('update', $this->task);

        $this->validate(
            ['newItem' => ['required', 'string', 'max:255']],
            attributes: ['newItem' => 'ítem'],
        );

        if ($this->items->count() >= self::MAX_ITEMS) {
            $this->addError('newItem', 'La lista admite hasta '.self::MAX_ITEMS.' ítems.');

            return;
        }

        $this->checklist()->add($this->task, $this->newItem);

        $this->newItem = '';
        $this->changed();
    }

    public function toggle(int $id): void
    {
        $this->authorize('update', $this->task);

        $item = $this->item($id);
        $this->checklist()->setDone($item, auth()->user(), ! $item->isDone());

        $this->changed();
    }

    public function rename(int $id, string $body): void
    {
        $this->authorize('update', $this->task);

        $body = trim($body);

        if ($body === '' || mb_strlen($body) > 255) {
            unset($this->items);

            return;
        }

        $this->checklist()->rename($this->item($id), $body);

        $this->changed();
    }

    public function remove(int $id): void
    {
        $this->authorize('update', $this->task);

        $this->checklist()->remove($this->item($id));

        $this->changed();
    }

    public function reorder(int|string $id, int $position): void
    {
        $this->authorize('update', $this->task);

        $this->checklist()->move($this->item((int) $id), $position);

        $this->changed();
    }

    public function render(): View
    {
        return view('livewire.tasks.checklist');
    }

    private function checklist(): ManageTaskChecklist
    {
        return app(ManageTaskChecklist::class);
    }

    private function item(int $id): TaskChecklistItem
    {
        return $this->task->checklistItems()->findOrFail($id);
    }

    private function changed(): void
    {
        unset($this->items);
        $this->dispatch('tasks-changed');
    }
}
