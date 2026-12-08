<?php

namespace App\Livewire\Navigation;

use App\Models\Client;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Organizations (clients) listed under "Organizaciones" in the sidebar
 * (registered as the item's `children` in config/navigation.php).
 *
 * Refreshes itself when a `clients-changed` event is dispatched, so the
 * organizations page keeps the sidebar in sync.
 */
class ClientLinks extends Component
{
    /**
     * Maximum organizations listed; the rest are reachable through "Ver todas".
     */
    public const LIMIT = 30;

    /**
     * Organization open in the current page, captured on mount because later
     * Livewire requests do not carry the page route.
     */
    public ?int $activeClientId = null;

    public function mount(): void
    {
        $routeClient = request()->route('client');

        $this->activeClientId = $routeClient instanceof Client ? $routeClient->id : null;
    }

    /**
     * Organizations of the current workspace, ordered by name.
     *
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        $workspace = app(CurrentWorkspace::class)->get();

        if ($workspace === null || ! auth()->user()->can('viewAny', [Client::class, $workspace])) {
            return new Collection;
        }

        return $workspace->clients()
            ->orderBy('name')
            ->limit(self::LIMIT + 1)
            ->get(['id', 'uuid', 'name', 'icon']);
    }

    #[On('clients-changed')]
    #[On('workspaces-changed')]
    public function refreshClients(): void
    {
        unset($this->clients);
    }

    public function render(): View
    {
        return view('livewire.navigation.client-links');
    }
}
