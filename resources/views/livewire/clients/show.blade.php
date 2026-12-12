@php
    $tabs = [
        'resumen' => ['label' => 'Resumen', 'icon' => 'chart-bar'],
        'wiki' => ['label' => 'Wiki propia', 'icon' => 'book-open'],
        'paginas' => ['label' => 'Páginas de proyectos', 'icon' => 'document-text'],
    ];
@endphp

<x-ui.page>
    <x-ui.page-header :title="$client->name"
                      :icon="$client->logoUrl() ? null : $client->icon"
                      :description="$client->description"
                      :breadcrumbs="[
                          ['label' => 'Organizaciones', 'link' => route('clients.index')],
                          ['label' => $client->name],
                      ]">
        <x-slot:actions>
            @if ($client->logoUrl())
                <x-app.client-logo :client="$client" size="sm" />
            @endif
            <x-app.copy-id :value="$client->uuid" of="de la organización" text="Copiar ID" class="text-sm" />
            <x-button icon="folder" text="Proyectos" sm outline :href="route('projects.index', ['organizacion' => $client->uuid])" wire:navigate />
            <x-button icon="book-open" text="Wiki" sm outline :href="route('clients.wiki', $client)" wire:navigate />
            <x-button icon="plus" text="Nueva página" sm wire:click="create" />
        </x-slot:actions>
    </x-ui.page-header>

    <div class="inline-flex items-center gap-1 rounded-lg bg-hover p-1" role="tablist" aria-label="Secciones de la organización">
        @foreach ($tabs as $value => $item)
            <button type="button" role="tab"
                    wire:key="tab-{{ $value }}"
                    wire:click="$set('tab', '{{ $value }}')"
                    aria-selected="{{ $tab === $value ? 'true' : 'false' }}"
                    @class([
                        'inline-flex h-7 items-center gap-1.5 rounded-md px-2.5 text-sm transition-colors',
                        'bg-surface font-medium text-ink shadow-xs' => $tab === $value,
                        'text-ink-muted hover:text-ink' => $tab !== $value,
                    ])>
                <x-icon :icon="$item['icon']" class="size-4" />
                {{ $item['label'] }}
            </button>
        @endforeach
    </div>

    @if ($tab === 'resumen')
        <x-ui.section>
            @include('livewire.clients.partials.summary', ['client' => $this->summaryClient, 'pages' => $this->recentPages])
        </x-ui.section>
    @elseif ($tab === 'wiki')
        <x-ui.section title="Wiki propia" description="Documentación de la organización, independiente de sus proyectos. Las páginas visibles para el cliente aparecen en el portal de sus usuarios.">
            @if ($this->tree === [])
                <x-ui.empty-state icon="book-open" title="La wiki está vacía" description="Crea la primera página; luego puedes agregarle subpáginas, archivos y etiquetas.">
                    <x-button icon="plus" text="Crear primera página" sm wire:click="create" />
                </x-ui.empty-state>
            @else
                <div class="rounded-lg border border-line bg-surface p-3">
                    <x-wiki.tree :nodes="$this->tree" />
                </div>
            @endif
        </x-ui.section>
    @else
        <x-ui.section title="Páginas de proyectos" description="Las wikis de los proyectos de esta organización.">
            <div class="max-w-sm">
                <x-input icon="magnifying-glass" placeholder="Buscar por título…" wire:model.live.debounce.300ms="search" />
            </div>

            @if ($this->projectPages->isEmpty())
                <x-ui.empty-state icon="folder" title="Sin proyectos" description="Esta organización aún no tiene proyectos con wiki." />
            @else
                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ($this->projectPages as $project)
                        <div wire:key="project-pages-{{ $project->id }}" class="rounded-lg border border-line bg-surface">
                            <div class="flex items-center gap-2 border-b border-line px-3 py-2">
                                <x-ui.item-icon :value="$project->icon" fallback="📁" />
                                <a href="{{ route('projects.show', $project) }}" wire:navigate class="min-w-0 flex-1 truncate text-sm font-medium text-ink hover:underline">{{ $project->name }}</a>
                                <span class="text-xs text-ink-muted">{{ trans_choice('{0} Sin páginas|{1} 1 página|[2,*] :count páginas', $project->pages->count()) }}</span>
                                <x-button icon="book-open" text="Wiki" xs flat :href="route('projects.wiki', $project)" wire:navigate />
                            </div>

                            @if ($project->pages->isEmpty())
                                <p class="px-3 py-3 text-sm text-ink-subtle">{{ filled($search) ? 'Ninguna página coincide.' : 'Sin páginas todavía.' }}</p>
                            @else
                                <ul class="py-1">
                                    @foreach ($project->pages as $page)
                                        <li wire:key="project-page-{{ $page->id }}">
                                            <a href="{{ route('pages.show', $page) }}" wire:navigate
                                               class="flex items-center gap-2 px-3 py-1 text-sm hover:bg-hover"
                                               @if (blank($search)) style="padding-left: {{ 0.75 + $page->depth * 1 }}rem" @endif>
                                                <x-ui.item-icon :value="$page->icon" fallback="📄" />
                                                <span class="min-w-0 flex-1 truncate text-ink">{{ $page->title }}</span>
                                                <span class="shrink-0 text-xs text-ink-subtle">{{ $page->updated_at->diffForHumans() }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.section>
    @endif

    <x-slide id="client-page-slide" wire="showForm" title="Nueva página de la organización" size="md">
        <form id="client-page-form" wire:submit="save" class="space-y-5">
            <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-4">
                <x-ui.icon-picker wire:model="icon" />
                <x-input label="Título *" wire:model="title" maxlength="255" />
            </div>
            <x-select.styled label="Dentro de" wire:model="parentId" :options="$this->parentOptions()" searchable placeholder="Raíz de la wiki" />
        </form>

        <x-slot:footer>
            <x-button flat color="secondary" text="Cancelar" sm wire:click="$set('showForm', false)" />
            <x-button type="submit" form="client-page-form" text="Crear página" sm loading="save" />
        </x-slot:footer>
    </x-slide>
</x-ui.page>
