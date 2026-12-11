{{--
    Quick status menu shared by every task on the board. A task's status dot
    dispatches `board-status-menu` ({ trigger, task, name, current, statuses });
    the menu opens under the dot, changes the status with setTaskStatus and
    copies the task id.

    One menu for the whole board, kept out of Livewire's morphing
    (wire:ignore) so the 60-second refresh never resets it. Fixed position, so
    the scrolling board does not clip it. It closes when its icon is clicked
    again, on a press anywhere else (captured, since task chips stop their
    clicks), when a task or the other menu opens, on Esc, scroll and resize.
--}}
<div wire:ignore
     x-data="{
         open: false,
         trigger: null,
         task: null,
         name: '',
         current: null,
         statuses: [],
         x: 0,
         y: 0,
         show(detail) {
             if (this.open && this.trigger === detail.trigger) {
                 this.open = false
                 return
             }
             this.trigger = detail.trigger
             this.task = detail.task
             this.name = detail.name
             this.current = detail.current
             this.statuses = detail.statuses
             const rect = detail.trigger.getBoundingClientRect()
             this.x = Math.max(8, Math.min(rect.right - 192, window.innerWidth - 200))
             this.y = rect.bottom + 4
             this.open = true
             this.$nextTick(() => {
                 const height = this.$refs.menu.offsetHeight
                 if (this.y + height > window.innerHeight - 8) {
                     this.y = Math.max(8, rect.top - height - 4)
                 }
                 this.$refs.menu.querySelector('[aria-checked=true]')?.focus()
             })
         },
         pick(statusId) {
             this.open = false
             if (statusId !== this.current) {
                 this.$wire.setTaskStatus(this.task, statusId)
             }
         },
         copyId() {
             this.open = false
             this.$tsui.copy(this.task).then((ok) => ok && this.$tsui.interaction('toast').success('ID copiado', 'El ID de la tarea está en el portapapeles.').send())
         },
     }"
     x-on:board-status-menu.window="show($event.detail)"
     x-on:keydown.escape.window.capture="if (open) { open = false; $event.preventDefault() }"
     x-on:scroll.window.capture="open = false"
     x-on:resize.window="open = false"
     x-on:pointerdown.window.capture="if (open && ! $refs.menu.contains($event.target) && ! trigger?.contains($event.target)) { open = false }"
     x-on:task-panel-open.window="open = false"
     x-on:board-checklist-menu.window="open = false">
    <div x-ref="menu" x-cloak x-show="open"
         x-bind:style="`left: ${x}px; top: ${y}px`"
         class="fixed z-[60] w-48 rounded-md border border-edge bg-elevated p-1 text-xs text-ink shadow-lg"
         role="menu" x-bind:aria-label="`Estado de «${name}»`" data-board-status-menu>
        <p class="px-1.5 pt-0.5 pb-1 text-[10px] text-ink-subtle">Estado</p>
        <template x-for="status in statuses" x-bind:key="status.id">
            <button type="button" role="menuitemradio" x-bind:aria-checked="status.id === current ? 'true' : 'false'"
                    x-on:click.stop="pick(status.id)"
                    class="flex w-full items-center gap-2 rounded px-1.5 py-1 text-left hover:bg-hover focus:bg-hover focus:outline-none">
                <span class="size-2.5 shrink-0 rounded-full bg-ink-subtle" x-bind:style="status.color ? `background-color: ${status.color}` : ''" aria-hidden="true"></span>
                <span class="min-w-0 flex-1 truncate" x-text="status.name"></span>
                <x-icon icon="check" class="size-3.5 shrink-0 text-ink-muted" x-show="status.id === current" />
            </button>
        </template>
        <div class="my-1 border-t border-line"></div>
        <button type="button" role="menuitem" x-on:click.stop="copyId()"
                class="flex w-full items-center gap-2 rounded px-1.5 py-1 text-left text-ink-muted hover:bg-hover hover:text-ink focus:bg-hover focus:outline-none">
            <x-icon icon="clipboard-document" class="size-3.5 shrink-0" />
            Copiar ID
        </button>
    </div>
</div>
