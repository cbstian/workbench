{{--
    Sidebar link.

    Props:
    - href:   destination URL (use route()).
    - icon:   Heroicons name rendered through TallStackUI <x-icon>.
    - emoji:  alternative to `icon`: a project's icon, emoji or `set:name` (<x-ui.item-icon>).
    - active: highlights the item for the current section.
--}}
@props([
    'href',
    'icon' => null,
    'emoji' => null,
    'active' => false,
])

<a href="{{ $href }}"
   wire:navigate
   @if ($active) aria-current="page" @endif
   {{ $attributes->class([
       'group flex h-8 min-w-0 items-center gap-2.5 rounded-md px-2 text-sm transition-colors',
       'bg-active font-medium text-ink' => $active,
       'text-ink-muted hover:bg-hover hover:text-ink' => ! $active,
   ]) }}>
    @if ($emoji)
        <x-ui.item-icon :value="$emoji" class="size-[18px] text-[15px]" />
    @elseif ($icon)
        <x-icon :icon="$icon" @class(['size-[18px] shrink-0', 'text-ink' => $active, 'text-ink-subtle group-hover:text-ink-muted' => ! $active]) />
    @endif
    <span class="truncate">{{ $slot }}</span>
</a>
