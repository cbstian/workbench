{{--
    Small button that copies a record's public id (its UUID) to the clipboard,
    so it can be handed to an agent that uses the MCP server, which looks
    organizations, projects and tasks up by UUID.

    Props:
    - value: the UUID to copy.
    - of: what it identifies, with its preposition, for the tooltip and toast («de la tarea», «del proyecto», «de la organización»).
    - text: optional visible text; without it only the icon shows.
--}}
@props(['value', 'of' => 'del registro', 'text' => null])

<button type="button"
        x-data="{ copied: false }"
        x-on:click.stop="$tsui.copy(@js($value)).then((ok) => {
            if (! ok) { return }
            copied = true
            setTimeout(() => copied = false, 1500)
            $tsui.interaction('toast').success('ID copiado', @js('El ID '.$of.' está en el portapapeles.')).send()
        })"
        title="Copiar ID {{ $of }} ({{ $value }})"
        data-copy-id="{{ $value }}"
        {{ $attributes->class('inline-flex items-center gap-1 rounded text-ink-muted hover:text-ink focus-visible:text-ink') }}>
    <x-icon icon="clipboard-document" class="size-4" x-show="! copied" />
    <x-icon icon="check" class="size-4" x-show="copied" x-cloak />
    @if ($text)
        <span>{{ $text }}</span>
    @else
        <span class="sr-only">Copiar ID {{ $of }}</span>
    @endif
</button>
