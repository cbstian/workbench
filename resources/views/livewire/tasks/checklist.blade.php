<div>
    @php($items = $this->items)
    @php($done = $items->filter->isDone()->count())
    @php($total = $items->count())
    <x-ui.section title="Lista de verificación">
        <div class="space-y-3">
            @if ($total > 0)
                <div class="flex items-center gap-3" data-checklist-progress="{{ $done }}/{{ $total }}">
                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-hover" role="progressbar"
                         aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}" aria-label="Progreso de la lista">
                        <div class="h-full rounded-full bg-accent transition-[width] duration-300" style="width: {{ round($done / $total * 100) }}%"></div>
                    </div>
                    <span class="shrink-0 text-xs text-ink-muted tabular-nums">{{ $done }}/{{ $total }}</span>
                </div>

                <ul class="space-y-0.5" @if ($this->canEdit) wire:sort="reorder" @endif>
                    @foreach ($items as $item)
                        <li wire:key="checklist-item-{{ $item->id }}" @if ($this->canEdit) wire:sort:item="{{ $item->id }}" @endif
                            class="group/item flex items-start gap-2 rounded-md px-1 py-1 hover:bg-hover"
                            x-data="{ editing: false }">
                            @if ($this->canEdit)
                                <button type="button" wire:sort:handle
                                        class="mt-0.5 shrink-0 cursor-grab text-ink-subtle opacity-0 transition-opacity group-hover/item:opacity-100 focus-visible:opacity-100 active:cursor-grabbing"
                                        title="Arrastrar para reordenar" aria-label="Reordenar «{{ $item->body }}»">
                                    <x-icon icon="ellipsis-vertical" class="size-4" />
                                </button>
                            @endif

                            <input type="checkbox" id="checklist-item-{{ $item->id }}" @checked($item->isDone())
                                   @if ($this->canEdit) wire:click="toggle({{ $item->id }})" @else disabled @endif
                                   class="mt-0.5 size-4 shrink-0 cursor-pointer rounded border-line-strong bg-surface text-accent focus:ring-accent disabled:cursor-default" />

                            <span x-show="! editing" @if ($this->canEdit) x-on:dblclick="editing = true; $nextTick(() => $refs.body.select())" title="Doble clic para editar" @endif
                                  @class(['min-w-0 flex-1 text-sm break-words', 'text-ink-muted line-through' => $item->isDone(), 'text-ink' => ! $item->isDone()])>{{ $item->body }}</span>

                            @if ($this->canEdit)
                                <input x-show="editing" x-cloak x-ref="body" type="text" maxlength="255" value="{{ $item->body }}"
                                       x-on:keydown.enter.prevent="$wire.rename({{ $item->id }}, $el.value); editing = false"
                                       x-on:keydown.escape.prevent.stop="$el.value = @js($item->body); editing = false"
                                       x-on:blur="if (editing) { $wire.rename({{ $item->id }}, $el.value); editing = false }"
                                       aria-label="Editar ítem"
                                       class="min-w-0 flex-1 rounded border-0 bg-transparent p-0 text-sm text-ink focus:ring-0" />

                                <button type="button" wire:click="remove({{ $item->id }})"
                                        class="mt-0.5 shrink-0 text-ink-subtle opacity-0 transition-opacity group-hover/item:opacity-100 hover:text-ink focus-visible:opacity-100"
                                        title="Quitar" aria-label="Quitar «{{ $item->body }}»">
                                    <x-icon icon="x-mark" class="size-4" />
                                </button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @elseif (! $this->canEdit)
                <p class="text-sm text-ink-muted">Sin ítems.</p>
            @endif

            @if ($this->canEdit)
                {{-- No <form>: the checklist sits inside the task form, under the description. --}}
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <x-input wire:model="newItem" placeholder="Agregar ítem…" maxlength="255"
                                 x-on:keydown.enter.prevent="$wire.add()" />
                    </div>
                    <x-button type="button" icon="plus" text="Agregar" sm flat wire:click="add" loading="add" />
                </div>
            @endif
        </div>
    </x-ui.section>
</div>
