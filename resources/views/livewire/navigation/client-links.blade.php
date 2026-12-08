<div class="space-y-0.5">
    @forelse ($this->clients->take(\App\Livewire\Navigation\ClientLinks::LIMIT) as $client)
        <x-app.nav-item :href="route('clients.show', $client)"
                        :emoji="$client->icon ?? '🏢'"
                        :active="$activeClientId === $client->id"
                        wire:key="nav-client-{{ $client->id }}">
            {{ $client->name }}
        </x-app.nav-item>
    @empty
        <p class="px-2 py-1 text-xs text-ink-subtle">Sin organizaciones</p>
    @endforelse

    @if ($this->clients->count() > \App\Livewire\Navigation\ClientLinks::LIMIT)
        <a href="{{ route('clients.index') }}" wire:navigate class="flex h-7 items-center rounded-md px-2 text-xs text-ink-subtle transition-colors hover:bg-hover hover:text-ink">
            Ver todas
        </a>
    @endif
</div>
