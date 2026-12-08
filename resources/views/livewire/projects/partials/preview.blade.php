{{--
    Quick view of a project over the projects list (Projects\Index).

    Variables:
    - $project: the previewed project with its task counts, or null.
--}}
<x-modal wire="showPreview" id="project-preview" :title="$project?->name ?? 'Vista rápida'" size="3xl" center scrollable>
    @if ($project)
        @php($state = $project->state())
        @php($total = (int) $project->tasks_count)
        @php($closed = (int) $project->closed_tasks_count)
        @php($overdue = (int) $project->open_overdue_tasks_count)
        @php($breakdown = $this->previewStatusBreakdown->filter(fn ($status) => $status->tasks_count > 0))

        <div class="space-y-6" wire:key="preview-{{ $project->uuid }}">
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.item-icon :value="$project->icon" fallback="📁" class="text-2xl" />
                <x-badge :text="$state->label()" :color="$state->badgeColor()" light round />
                @if ($project->client)
                    <span class="inline-flex items-center gap-1.5 text-sm text-ink-muted">
                        <x-app.client-logo :client="$project->client" size="sm" />
                        {{ $project->client->name }}
                    </span>
                @endif
            </div>

            @if (filled($project->description))
                <p class="text-sm whitespace-pre-line text-ink-muted">{{ $project->description }}</p>
            @endif

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <x-ui.stat label="Abiertas" :value="$total - $closed" />
                <x-ui.stat label="Cerradas" :value="$closed" :hint="$total > 0 ? round($closed / $total * 100).' % de avance' : null" />
                <x-ui.stat label="Vencidas" :value="$overdue" tone="danger" />
                <x-ui.stat label="Páginas wiki" :value="(int) $project->pages_count" />
            </div>

            @if ($breakdown->isNotEmpty())
                <section class="space-y-2">
                    <h3 class="text-xs font-medium text-ink-muted">Tareas por estado</h3>
                    <div class="flex h-2 overflow-hidden rounded-full bg-line">
                        @foreach ($breakdown as $status)
                            <div class="h-full" style="width: {{ $status->tasks_count / max($total, 1) * 100 }}%; background-color: {{ $status->color }}" title="{{ $status->name }}: {{ $status->tasks_count }}"></div>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($breakdown as $status)
                            <x-app.color-tag :color="$status->color" :text="$status->name.' · '.$status->tasks_count" />
                        @endforeach
                    </div>
                </section>
            @endif

            <dl class="grid gap-x-6 gap-y-3 rounded-lg border border-line bg-surface-muted p-4 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-4">
                    <dt class="text-ink-muted">Prioridad</dt>
                    <dd class="inline-flex items-center gap-1.5 text-ink">
                        <span class="size-2 rounded-full {{ $project->priority->dotClass() }}" aria-hidden="true"></span>
                        {{ $project->priority->label() }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-ink-muted">Término</dt>
                    <dd @class(['font-medium text-overdue' => $project->isOverdue(), 'text-ink' => ! $project->isOverdue()])>
                        {{ $project->due_on?->translatedFormat('j M Y') ?? 'Sin fecha' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-ink-muted">Visibilidad</dt>
                    <dd class="text-ink">{{ $project->is_visible_to_client ? 'Visible para el cliente' : 'Oculto para el cliente' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-ink-muted">Creado</dt>
                    <dd class="text-right text-ink">
                        {{ $project->created_at->translatedFormat('j M Y') }}
                        @if ($project->creator)
                            <span class="text-ink-muted">· {{ $project->creator->name }}</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-ink-muted">Actualizado</dt>
                    <dd class="text-ink" title="{{ $project->updated_at->translatedFormat('j M Y H:i') }}">{{ $project->updated_at->diffForHumans() }}</dd>
                </div>
                @if ($project->isPaused())
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted">Pausado</dt>
                        <dd class="text-right text-ink">
                            {{ $project->paused_at->translatedFormat('j M Y') }}
                            @if ($project->pauser)
                                <span class="text-ink-muted">· {{ $project->pauser->name }}</span>
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>

            <div class="grid gap-6 sm:grid-cols-2">
                <section class="space-y-2">
                    <h3 class="text-xs font-medium text-ink-muted">Equipo</h3>
                    @forelse ($project->members as $member)
                        <div class="flex items-center gap-2 text-sm text-ink">
                            <x-app.avatar :name="$member->name" class="size-6" />
                            {{ $member->name }}
                        </div>
                    @empty
                        <p class="text-sm text-ink-subtle">Sin integrantes asignados.</p>
                    @endforelse
                </section>

                <section class="space-y-2">
                    <h3 class="text-xs font-medium text-ink-muted">Próximos términos</h3>
                    @forelse ($this->previewUpcomingTasks as $task)
                        <a href="{{ route('tasks.show', $task) }}" wire:navigate class="flex items-center gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-hover">
                            <span class="size-2 shrink-0 rounded-full bg-ink-subtle" @if ($task->status?->color) style="background-color: {{ $task->status->color }}" @endif title="{{ $task->status?->name }}"></span>
                            <span class="min-w-0 flex-1 truncate text-ink">{{ $task->name }}</span>
                            <time datetime="{{ $task->ends_on->toDateString() }}" @class(['shrink-0 text-xs tabular-nums', 'font-medium text-overdue' => $task->ends_on->isBefore(today()), 'text-ink-muted' => ! $task->ends_on->isBefore(today())])>
                                {{ $task->ends_on->translatedFormat('j M') }}
                            </time>
                        </a>
                    @empty
                        <p class="text-sm text-ink-subtle">No hay tareas abiertas con fecha de término.</p>
                    @endforelse
                </section>
            </div>
        </div>
    @endif

    <x-slot:footer>
        <div class="flex w-full flex-wrap justify-end gap-2">
            <x-button flat color="secondary" text="Cerrar" sm wire:click="$set('showPreview', false)" />
            @if ($project)
                @can('configure', $project)
                    <x-button outline icon="cog-6-tooth" text="Configurar" sm :href="route('projects.settings', $project)" wire:navigate />
                @endcan
                <x-button icon="arrow-top-right-on-square" text="Abrir proyecto" sm :href="route('projects.show', $project)" wire:navigate />
            @endif
        </div>
    </x-slot:footer>
</x-modal>
