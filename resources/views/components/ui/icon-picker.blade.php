{{--
    Icon picker (pages, projects). A square button shows the current icon;
    clicking it opens a panel with three tabs:
    - Emojis: searchable emoji grid in Spanish (emoji-picker-element).
    - Tecnologías: technology logos from Simple Icons, in their brand color.
    - Técnicos: line icons from Tabler (server, database, terminal…).
    Behaviour lives in resources/js/modules/icon-picker.js. The value is an
    emoji or `set:name` (`si:laravel`, `tabler:database`); see App\Support\ItemIcon.

    Props:
    - label:       field label (default "Icono").
    - placeholder: emoji shown faded when there is no value (default 📄).

    Bind it like any field, inside a Livewire component:

        <x-ui.icon-picker wire:model="form.icon" placeholder="📁" />
--}}
@props([
    'label' => 'Icono',
    'placeholder' => '📄',
])

@php($property = $attributes->wire('model')->value())
@php($tabs = ['emoji' => 'Emojis', 'si' => 'Tecnologías', 'tabler' => 'Técnicos'])

<div x-data="wbIconPicker($wire.entangle(@js($property)), @js(route('item-icons.search')))"
     x-on:keydown.escape.stop="close()"
     {{ $attributes->whereDoesntStartWith('wire:model')->class('relative') }}>
    @if ($label)
        <x-label :label="$label" />
    @endif

    <button type="button" x-ref="trigger" x-on:click="toggle()"
            class="mt-1 flex size-9 items-center justify-center rounded-md border border-line-strong bg-surface text-xl leading-none shadow-xs transition hover:bg-hover focus:ring-2 focus:ring-ring focus:outline-none"
            x-bind:aria-expanded="open" aria-haspopup="dialog" aria-label="Elegir icono">
        <span x-show="currentSvg" x-html="currentSvg" class="flex size-5 items-center justify-center" aria-hidden="true"></span>
        <span x-show="value && ! isIcon" x-text="isIcon ? '' : value" aria-hidden="true"></span>
        <span x-show="! value" class="opacity-40 grayscale" aria-hidden="true">{{ $placeholder }}</span>
    </button>

    {{-- Rendered in place, not teleported: a click inside must not count as a click outside a slide. --}}
    <div x-cloak x-show="open" x-transition.opacity.duration.100ms
         x-on:click.outside="if (! $refs.trigger.contains($event.target)) close()"
         class="absolute top-full left-0 z-50 mt-1.5 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-edge bg-elevated shadow-lg"
         role="dialog" aria-label="Elegir icono">
        <div class="flex gap-1 border-b border-line p-1.5" role="tablist">
            @foreach ($tabs as $key => $tabLabel)
                <button type="button" role="tab" x-on:click="show(@js($key))"
                        x-bind:aria-selected="tab === @js($key)"
                        x-bind:class="tab === @js($key) ? 'bg-active text-ink font-medium' : 'text-ink-muted hover:bg-hover hover:text-ink'"
                        class="flex-1 rounded-md px-2 py-1 text-xs transition-colors">
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>

        <div x-show="tab === 'emoji'">
            <div x-ref="host" wire:ignore></div>
            <div x-show="loading" class="flex h-80 items-center justify-center text-sm text-ink-muted">Cargando emojis…</div>
        </div>

        <div x-show="tab !== 'emoji'" class="flex h-80 flex-col">
            <div class="p-2">
                <input type="search" x-ref="search" x-model.debounce.250ms="query"
                       x-bind:placeholder="tab === 'si' ? 'Buscar: laravel, docker, postgres…' : 'Buscar: server, database, terminal…'"
                       aria-label="Buscar icono"
                       class="w-full rounded-md border border-line-strong bg-surface px-2 py-1.5 text-sm text-ink placeholder:text-ink-subtle focus:border-line-strong focus:ring-2 focus:ring-ring focus:outline-none">
            </div>

            <div class="min-w-0 flex-1 overflow-y-auto px-2 pb-2">
                <div class="grid grid-cols-8 gap-0.5">
                    <template x-for="icon in results" x-bind:key="icon.value">
                        <button type="button" x-on:click="choose(icon.value)" x-bind:title="icon.label" x-bind:aria-label="icon.label"
                                x-bind:class="value === icon.value ? 'bg-active' : 'hover:bg-hover'"
                                class="flex aspect-square items-center justify-center rounded-md p-1.5 text-ink transition-colors">
                            <span class="flex size-5 items-center justify-center" x-html="icon.svg"></span>
                        </button>
                    </template>
                </div>

                <p x-show="! searching && results.length === 0" class="py-10 text-center text-sm text-ink-muted">Sin resultados.</p>
            </div>
        </div>

        <div class="flex items-center justify-between border-t border-line px-3 py-2">
            <span class="text-xs text-ink-subtle"
                  x-text="tab === 'emoji' ? 'Busca en español: «carpeta», «libro»…' : 'Busca en inglés: docker, database…'"></span>
            <button type="button" x-on:click="clear()" x-show="value"
                    class="rounded px-2 py-1 text-xs text-ink-muted hover:bg-hover hover:text-ink">
                Quitar
            </button>
        </div>
    </div>

    <x-error :property="$property" />
</div>
