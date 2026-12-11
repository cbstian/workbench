<x-ui.page>
    <x-ui.page-header title="Proyectos"
                      :description="$this->selectedClient ? 'Proyectos de '.$this->selectedClient->name.'.' : 'Proyectos de '.$this->workspace->name.'.'">
        @if ($this->canCreate)
            <x-slot:actions>
                <x-button icon="plus" text="Nuevo proyecto" sm wire:click="create" />
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    @if ($this->clientFilterOptions !== [])
        <div class="max-w-xs">
            <x-select.styled wire:model.live="client" :options="$this->clientFilterOptions" placeholder="Todas las organizaciones" searchable />
        </div>
    @endif

    <x-table :headers="$this->headers"
             :rows="$this->rows"
             :sort="$sort"
             :quantity="\App\Livewire\Projects\Index::PAGE_SIZES"
             :placeholders="['search' => 'Buscar proyectos…', 'empty' => 'No encontramos proyectos con ese criterio.']"
             filter
             paginate
             loading
             striped>
        @interact('column_name', $row)
            <div class="flex min-w-0 max-w-sm items-start gap-2.5">
                <x-ui.item-icon :value="$row->icon" fallback="📁" class="mt-0.5 text-base" />
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('projects.show', $row) }}" wire:navigate class="truncate font-medium text-ink hover:underline">{{ $row->name }}</a>
                        @if ($row->is_visible_to_client)
                            <x-icon icon="eye" class="size-3.5 shrink-0 text-ink-subtle" title="Visible para el cliente" />
                        @endif
                    </div>
                    @if (filled($row->description))
                        <p class="truncate text-xs text-ink-muted">{{ $row->description }}</p>
                    @endif
                </div>
            </div>
        @endinteract

        @interact('column_client', $row)
            @if ($row->client)
                <span class="flex items-center gap-2">
                    <x-app.client-logo :client="$row->client" size="sm" />
                    <span class="truncate text-ink">{{ $row->client->name }}</span>
                </span>
            @else
                <span class="text-ink-subtle">—</span>
            @endif
        @endinteract

        @interact('column_state', $row)
            @php($state = $row->state())
            <x-badge :text="$state->label()" :color="$state->badgeColor()" light round />
        @endinteract

        @interact('column_priority', $row)
            <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-ink-muted">
                <span class="size-2 shrink-0 rounded-full {{ $row->priority->dotClass() }}" aria-hidden="true"></span>
                {{ $row->priority->label() }}
            </span>
        @endinteract

        @interact('column_tasks', $row)
            @php($total = (int) $row->tasks_count)
            @php($closed = (int) $row->closed_tasks_count)
            @php($overdue = (int) $row->open_overdue_tasks_count)
            @if ($total === 0)
                <span class="text-ink-subtle">—</span>
            @else
                <div class="w-28" title="{{ $closed }} de {{ $total }} tareas cerradas">
                    <div class="flex items-baseline justify-between gap-2 text-xs tabular-nums">
                        <span class="text-ink">{{ $closed }}/{{ $total }}</span>
                        @if ($overdue > 0)
                            <span class="text-overdue">{{ $overdue }} {{ $overdue === 1 ? 'vencida' : 'vencidas' }}</span>
                        @endif
                    </div>
                    <div class="mt-1 h-1 overflow-hidden rounded-full bg-line">
                        <div class="h-full rounded-full bg-accent" style="width: {{ round($closed / $total * 100) }}%"></div>
                    </div>
                </div>
            @endif
        @endinteract

        @interact('column_due_on', $row)
            @if ($row->due_on)
                <time datetime="{{ $row->due_on->toDateString() }}" @class(['whitespace-nowrap', 'font-medium text-overdue' => $row->isOverdue(), 'text-ink-muted' => ! $row->isOverdue()])>
                    {{ $row->due_on->translatedFormat('j M Y') }}
                </time>
            @else
                <span class="text-ink-subtle">—</span>
            @endif
        @endinteract

        @interact('column_action', $row)
            <div class="flex items-center justify-end gap-1">
                <x-button.circle icon="eye" sm flat color="secondary" wire:click="preview('{{ $row->uuid }}')" :aria-label="'Vista rápida de '.$row->name" title="Vista rápida" />
                <x-dropdown icon="ellipsis-horizontal" static>
                    <x-dropdown.items icon="eye" text="Vista rápida" wire:click="preview('{{ $row->uuid }}')" />
                    <x-dropdown.items icon="arrow-top-right-on-square" text="Abrir" :href="route('projects.show', $row)" navigate />
                    <x-dropdown.items icon="clipboard-document" text="Copiar ID"
                                      x-on:click="$tsui.copy(@js($row->uuid)).then((ok) => ok && $tsui.interaction('toast').success('ID copiado', 'El ID del proyecto está en el portapapeles.').send())" />
                    @can('configure', $row)
                        <x-dropdown.items icon="cog-6-tooth" text="Configurar" :href="route('projects.settings', $row)" navigate />
                    @endcan
                    @can('delete', $row)
                        <x-dropdown.items icon="trash" text="Enviar a la papelera" separator wire:click="confirmDelete('{{ $row->uuid }}')" />
                    @endcan
                </x-dropdown>
            </div>
        @endinteract
    </x-table>

    @include('livewire.projects.partials.preview', ['project' => $this->previewProject])

    @if ($this->canCreate)
        <x-slide wire="showForm" title="Nuevo proyecto" size="xl">
            <form id="project-form" wire:submit="save" class="space-y-6">
                @include('livewire.projects.partials.fields', ['clientOptions' => $this->clientOptions])

                <x-select.styled label="Equipo" wire:model="form.team_ids" :options="$this->teamOptions"
                                 select="label:label|value:value|description:description"
                                 multiple searchable
                                 hint="Admins y miembros del espacio. Puedes cambiarlo después en la configuración." />
            </form>

            <x-slot:footer>
                <x-button flat color="secondary" text="Cancelar" sm wire:click="$set('showForm', false)" />
                <x-button type="submit" form="project-form" text="Crear proyecto" sm loading="save" />
            </x-slot:footer>
        </x-slide>
    @endif
</x-ui.page>
