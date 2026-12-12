<x-ui.page>
    <x-ui.page-header title="Organizaciones" icon="🏢"
                      :description="'Organizaciones de '.$this->workspace->name.'. Agrupan proyectos, usuarios cliente y su propia documentación.'">
        <x-slot:actions>
            <x-button icon="plus" text="Nueva organización" sm wire:click="create" />
        </x-slot:actions>
    </x-ui.page-header>

    <div class="max-w-sm">
        <x-input icon="magnifying-glass" placeholder="Buscar organizaciones…" wire:model.live.debounce.300ms="search" />
    </div>

    @if ($this->clients->isEmpty())
        @if ($search !== '')
            <x-ui.empty-state icon="magnifying-glass" title="No encontramos organizaciones con ese criterio." />
        @else
            <x-ui.empty-state icon="building-office" title="Aún no hay organizaciones"
                              description="Crea una organización para agrupar proyectos, usuarios cliente y documentación.">
                <x-button icon="plus" text="Nueva organización" sm wire:click="create" />
            </x-ui.empty-state>
        @endif
    @else
        <ul class="divide-y divide-line rounded-lg border border-line bg-surface">
            @foreach ($this->clients as $client)
                @php($summary = $client->progressSummary())
                <li wire:key="client-{{ $client->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                    <x-app.client-logo :client="$client" />

                    <div class="min-w-0 flex-1 basis-48">
                        <a href="{{ route('clients.show', $client) }}" wire:navigate class="block truncate text-sm font-medium text-ink hover:underline">{{ $client->name }}</a>
                        <p class="truncate text-xs text-ink-muted">{{ $client->description ?? 'Sin descripción' }}</p>
                    </div>

                    <div class="hidden shrink-0 flex-wrap items-center gap-1.5 md:flex">
                        @forelse ($summary['states'] as $state => $count)
                            @php($projectState = \App\Enums\ProjectState::from($state))
                            <x-badge :text="$projectState->label().' · '.$count" :color="$projectState->badgeColor()" light round />
                        @empty
                            <x-badge text="Sin proyectos" color="secondary" light round />
                        @endforelse
                    </div>

                    <div class="w-36 shrink-0" title="{{ $summary['closed'] }} de {{ $summary['tasks'] }} tareas cerradas">
                        @if ($summary['tasks'] === 0)
                            <span class="text-xs text-ink-subtle">Sin tareas</span>
                        @else
                            <div class="flex items-baseline justify-between gap-2 text-xs tabular-nums">
                                <span class="text-ink">{{ $summary['percent'] }} %</span>
                                @if ($summary['overdue'] > 0)
                                    <span class="text-overdue">{{ $summary['overdue'] }} {{ $summary['overdue'] === 1 ? 'vencida' : 'vencidas' }}</span>
                                @else
                                    <span class="text-ink-muted">{{ $summary['closed'] }}/{{ $summary['tasks'] }}</span>
                                @endif
                            </div>
                            <div class="mt-1 h-1 overflow-hidden rounded-full bg-line">
                                <div class="h-full rounded-full bg-accent" style="width: {{ $summary['percent'] }}%"></div>
                            </div>
                        @endif
                    </div>

                    <div class="hidden w-24 shrink-0 items-center sm:flex" title="{{ $client->users->pluck('name')->join(', ') ?: 'Sin usuarios' }}">
                        @forelse ($client->users->take(4) as $clientUser)
                            <x-app.avatar :name="$clientUser->name" class="-ml-1.5 size-6 ring-2 ring-surface first:ml-0" />
                        @empty
                            <span class="text-xs text-ink-subtle">Sin usuarios</span>
                        @endforelse
                        @if ($client->users->count() > 4)
                            <span class="ml-1 text-xs text-ink-muted">+{{ $client->users->count() - 4 }}</span>
                        @endif
                    </div>

                    <x-button icon="eye" text="Vista rápida" sm flat wire:click="preview('{{ $client->uuid }}')" />

                    <x-dropdown icon="ellipsis-horizontal" static>
                        <x-dropdown.items icon="arrow-top-right-on-square" text="Abrir" :href="route('clients.show', $client)" navigate />
                        <x-dropdown.items icon="book-open" text="Wiki" :href="route('clients.wiki', $client)" navigate />
                        <x-dropdown.items icon="folder" text="Ver proyectos" :href="route('projects.index', ['organizacion' => $client->uuid])" navigate />
                        <x-dropdown.items icon="clipboard-document" text="Copiar ID"
                                          x-on:click="$tsui.copy(@js($client->uuid)).then((ok) => ok && $tsui.interaction('toast').success('ID copiado', 'El ID de la organización está en el portapapeles.').send())" />
                        <x-dropdown.items icon="pencil-square" text="Editar" wire:click="edit('{{ $client->uuid }}')" />
                        @foreach ($client->users as $clientUser)
                            @can('impersonate', $clientUser)
                                <x-dropdown.items icon="eye"
                                                  :text="$client->users->count() > 1 ? 'Ver como '.$clientUser->name : 'Ver como este cliente'"
                                                  :separator="$loop->first"
                                                  wire:click="impersonate('{{ $client->uuid }}', '{{ $clientUser->uuid }}')" />
                            @endcan
                        @endforeach
                        <x-dropdown.items icon="trash" text="Enviar a la papelera" separator wire:click="confirmDelete('{{ $client->uuid }}')" />
                    </x-dropdown>
                </li>
            @endforeach
        </ul>
    @endif

    @include('livewire.clients.partials.preview', ['client' => $this->previewClient])

    <x-slide wire="showForm" :title="$form->client ? 'Editar organización' : 'Nueva organización'" size="lg">
        <form id="client-form" wire:submit="save" class="space-y-5">
            <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-4">
                <x-ui.icon-picker wire:model="form.icon" placeholder="🏢" />
                <x-input label="Nombre *" wire:model="form.name" />
            </div>
            <x-textarea label="Descripción" wire:model="form.description" rows="3" />
            <x-color label="Color" wire:model="form.color" picker clearable hint="Identifica a la organización en listados y proyectos." />

            <div class="space-y-2">
                @if ($form->client?->logo_path && ! $form->removeLogo && ! $form->logo)
                    <div class="flex items-center gap-3">
                        <x-app.client-logo :client="$form->client" size="lg" />
                        <x-button text="Quitar logo" sm flat color="red" wire:click="$set('form.removeLogo', true)" />
                    </div>
                @endif

                <x-upload label="Logo" wire:model="form.logo" accept="image/*" tip="PNG, JPG o WEBP de hasta 2 MB" delete
                          hint="Si tiene logo se muestra en lugar del icono." />
            </div>
        </form>

        <x-slot:footer>
            <x-button flat color="secondary" text="Cancelar" sm wire:click="$set('showForm', false)" />
            <x-button type="submit" form="client-form" text="Guardar" sm loading="save" />
        </x-slot:footer>
    </x-slide>
</x-ui.page>
