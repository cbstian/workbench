{{--
    Checklist of a task being created: the items live in the browser and reach
    the component's `pendingChecklist` property with the next request (save).
    The component stores them once the task exists. Same look as
    livewire/tasks/checklist, without ticking (a new item starts unticked).

    Expects $editorKey, which changes on every opening, so the list starts empty.
--}}
<div wire:key="pending-checklist-{{ $editorKey }}"
     x-data="{
         items: $wire.entangle('pendingChecklist'),
         draft: '',
         add() {
             const body = this.draft.trim()
             if (body === '' || this.items.length >= {{ \App\Livewire\Tasks\Checklist::MAX_ITEMS }}) { return }
             this.items.push(body.slice(0, 255))
             this.draft = ''
         },
         remove(index) {
             this.items.splice(index, 1)
         },
     }">
    <x-ui.section title="Lista de verificación">
        <div class="space-y-3">
            <ul class="space-y-0.5" x-show="items.length > 0" x-cloak>
                <template x-for="(item, index) in items" x-bind:key="index + item">
                    <li class="group/item flex items-start gap-2 rounded-md px-1 py-1 hover:bg-hover">
                        <input type="checkbox" disabled
                               class="mt-0.5 size-4 shrink-0 rounded border-line-strong bg-surface text-accent" />
                        <span class="min-w-0 flex-1 text-sm break-words text-ink" x-text="item"></span>
                        <button type="button" x-on:click="remove(index)"
                                class="mt-0.5 shrink-0 text-ink-subtle opacity-0 transition-opacity group-hover/item:opacity-100 hover:text-ink focus-visible:opacity-100"
                                title="Quitar" x-bind:aria-label="`Quitar «${item}»`">
                            <x-icon icon="x-mark" class="size-4" />
                        </button>
                    </li>
                </template>
            </ul>

            <div class="flex items-start gap-2">
                <div class="min-w-0 flex-1">
                    <x-input x-model="draft" placeholder="Agregar ítem…" maxlength="255"
                             x-on:keydown.enter.prevent="add()" />
                </div>
                <x-button type="button" icon="plus" text="Agregar" sm flat x-on:click="add()" />
            </div>
        </div>
    </x-ui.section>
</div>
