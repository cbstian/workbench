{{--
    Quick checklist menu shared by every task on the board. A task's checklist
    icon dispatches `board-checklist-menu` ({ trigger, task, name, items });
    the menu opens under the icon to tick items (toggleChecklistItem) and add
    new ones (addChecklistItem). Both return the saved checklist, which
    replaces the list shown.

    Same approach as board/partials/status-menu: one menu, kept out of
    Livewire's morphing (wire:ignore), fixed position, the same ways to close
    (its icon again, a press elsewhere, opening a task or the other menu, Esc,
    outside scroll and resize).
--}}
<div wire:ignore
     x-data="{
         open: false,
         trigger: null,
         task: null,
         name: '',
         items: [],
         draft: '',
         busy: false,
         x: 0,
         y: 0,
         get done() { return this.items.filter((item) => item.done).length },
         show(detail) {
             if (this.open && this.trigger === detail.trigger) {
                 this.open = false
                 return
             }
             this.trigger = detail.trigger
             this.task = detail.task
             this.name = detail.name
             this.items = detail.items
             this.draft = ''
             const rect = detail.trigger.getBoundingClientRect()
             this.x = Math.max(8, Math.min(rect.left, window.innerWidth - 296))
             this.y = rect.bottom + 4
             this.open = true
             this.$nextTick(() => {
                 const height = this.$refs.menu.offsetHeight
                 if (this.y + height > window.innerHeight - 8) {
                     this.y = Math.max(8, rect.top - height - 4)
                 }
                 this.$refs.draft.focus()
             })
         },
         async toggle(item) {
             item.done = ! item.done
             this.items = await this.$wire.toggleChecklistItem(this.task, item.id)
         },
         async add() {
             const body = this.draft.trim()
             if (body === '' || this.busy) { return }
             this.busy = true
             this.draft = ''
             this.items = await this.$wire.addChecklistItem(this.task, body)
             this.busy = false
             this.$nextTick(() => this.$refs.draft.focus())
         },
         openTask() {
             this.open = false
             this.$dispatch('task-panel-open', { task: this.task })
         },
     }"
     x-on:board-checklist-menu.window="show($event.detail)"
     x-on:keydown.escape.window.capture="if (open) { open = false; $event.preventDefault() }"
     x-on:scroll.window.capture="if (open && ! $refs.menu.contains($event.target)) { open = false }"
     x-on:resize.window="open = false"
     x-on:pointerdown.window.capture="if (open && ! $refs.menu.contains($event.target) && ! trigger?.contains($event.target)) { open = false }"
     x-on:task-panel-open.window="open = false"
     x-on:board-status-menu.window="open = false">
    <div x-ref="menu" x-cloak x-show="open"
         x-bind:style="`left: ${x}px; top: ${y}px`"
         class="fixed z-[60] w-72 rounded-md border border-edge bg-elevated p-2 text-xs text-ink shadow-lg"
         role="dialog" x-bind:aria-label="`Lista de verificación de «${name}»`" data-board-checklist-menu>
        <div class="flex items-center gap-2 px-1 pb-1.5">
            <p class="min-w-0 flex-1 truncate font-medium" x-text="name"></p>
            <span class="shrink-0 text-ink-subtle tabular-nums" x-show="items.length > 0" x-text="`${done}/${items.length}`"></span>
        </div>

        <ul class="max-h-60 space-y-0.5 overflow-y-auto" x-show="items.length > 0">
            <template x-for="item in items" x-bind:key="item.id">
                <li>
                    <label class="flex cursor-pointer items-start gap-2 rounded px-1 py-1 hover:bg-hover">
                        <input type="checkbox" x-bind:checked="item.done" x-on:change="toggle(item)"
                               class="mt-px size-3.5 shrink-0 cursor-pointer rounded border-line-strong bg-surface text-accent focus:ring-accent" />
                        <span class="min-w-0 flex-1 break-words" x-bind:class="item.done ? 'text-ink-muted line-through' : ''" x-text="item.body"></span>
                    </label>
                </li>
            </template>
        </ul>
        <p class="px-1 pb-1 text-ink-muted" x-show="items.length === 0">Sin ítems todavía.</p>

        <div class="mt-1.5 flex items-center gap-1 border-t border-line pt-2">
            <input type="text" x-ref="draft" x-model="draft" maxlength="255" placeholder="Agregar ítem…"
                   x-on:keydown.enter.prevent="add()"
                   aria-label="Nuevo ítem"
                   class="min-w-0 flex-1 rounded border border-line bg-surface px-2 py-1 text-xs text-ink placeholder:text-ink-subtle focus:border-line-strong focus:ring-0" />
            <button type="button" x-on:click="add()" x-bind:disabled="busy || draft.trim() === ''"
                    class="shrink-0 rounded p-1 text-ink-muted hover:bg-hover hover:text-ink disabled:opacity-40"
                    title="Agregar" aria-label="Agregar ítem">
                <x-icon icon="plus" class="size-4" />
            </button>
        </div>

        <button type="button" x-on:click="openTask()"
                class="mt-1 flex w-full items-center gap-1.5 rounded px-1 py-1 text-left text-ink-muted hover:bg-hover hover:text-ink">
            <x-icon icon="arrow-top-right-on-square" class="size-3.5" />
            Abrir tarea
        </button>
    </div>
</div>
