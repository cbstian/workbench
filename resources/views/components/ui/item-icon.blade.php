{{--
    Icon of a project or a wiki page (App\Support\ItemIcon): an emoji as
    text, or an SVG icon (`si:laravel`, `tabler:database`) sized to the font,
    so it follows the size of the surrounding text like an emoji does.

    Props:
    - value:    the stored icon (emoji or `set:name`).
    - fallback: emoji shown when there is no value (default none).

    Usage:
        <x-ui.item-icon :value="$project->icon" fallback="📁" class="text-lg" />
--}}
@props([
    'value' => null,
    'fallback' => null,
])

@php($icons = app(\App\Support\ItemIcon::class))
@php($icon = filled($value) ? $value : $fallback)
@php($svg = $icons->svg($icon, 'size-[1.05em]'))
@php($icon = $svg === null && $icons->isSvg($icon) ? $fallback : $icon)

@if (filled($icon))
    <span {{ $attributes->class('inline-flex shrink-0 items-center justify-center leading-none') }} aria-hidden="true">@if ($svg){!! $svg !!}@else{{ $icon }}@endif</span>
@endif
