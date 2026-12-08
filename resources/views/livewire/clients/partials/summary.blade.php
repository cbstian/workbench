{{--
    Summary of an organization (client): figures, projects with their progress,
    users and latest documentation. Used by the quick view (Clients\Index) and
    the «Resumen» tab of the detail page (Clients\Show).

    Variables:
    - $client: the organization, loaded with Client::withSummary().
    - $pages:  latest pages of its wiki and of its projects' wikis.
--}}
@php($summary = $client->progressSummary())

<div class="space-y-6">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <x-ui.stat label="Proyectos" :value="$summary['projects']" />
        <x-ui.stat label="Tareas abiertas" :value="$summary['open']" />
        <x-ui.stat label="Tareas cerradas" :value="$summary['closed']"
                   :hint="$summary['percent'] !== null ? $summary['percent'].' % de avance' : 'sin tareas'" />
        <x-ui.stat label="Vencidas" :value="$summary['overdue']" tone="danger" />
        <x-ui.stat label="Páginas" :value="(int) $client->pages_count" hint="en su wiki propia" />
    </div>

    <section class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xs font-medium text-ink-muted">Proyectos</h3>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($summary['states'] as $state => $count)
                    @php($projectState = \App\Enums\ProjectState::from($state))
                    <x-badge :text="$projectState->label().' · '.$count" :color="$projectState->badgeColor()" light round />
                @endforeach
            </div>
        </div>

        @forelse ($client->projects as $project)
            @php($total = (int) $project->tasks_count)
            @php($closed = (int) $project->closed_tasks_count)
            @php($overdue = (int) $project->open_overdue_tasks_count)
            @php($state = $project->state())
            <a href="{{ route('projects.show', $project) }}" wire:navigate wire:key="summary-project-{{ $project->id }}"
               class="flex items-center gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-hover">
                <x-ui.item-icon :value="$project->icon" fallback="📁" />
                <span class="min-w-0 flex-1 truncate text-ink">{{ $project->name }}</span>
                <x-badge :text="$state->label()" :color="$state->badgeColor()" light round xs />
                <div class="w-32 shrink-0" title="{{ $closed }} de {{ $total }} tareas cerradas">
                    @if ($total === 0)
                        <span class="text-xs text-ink-subtle">Sin tareas</span>
                    @else
                        <div class="flex items-baseline justify-between gap-2 text-xs tabular-nums">
                            <span class="text-ink">{{ $closed }}/{{ $total }}</span>
                            @if ($overdue > 0)
                                <span class="text-overdue">{{ $overdue }} {{ $overdue === 1 ? 'vencida' : 'vencidas' }}</span>
                            @endif
                        </div>
                        <div class="mt-1 h-1 overflow-hidden rounded-full bg-line">
                            <div class="h-full rounded-full bg-accent" style="width: {{ round($closed / $total * 100) }}%"></div>
                        </div>
                    @endif
                </div>
            </a>
        @empty
            <p class="text-sm text-ink-subtle">Aún no tiene proyectos.</p>
        @endforelse
    </section>

    <div class="grid gap-6 sm:grid-cols-2">
        <section class="space-y-2">
            <h3 class="text-xs font-medium text-ink-muted">Usuarios</h3>
            @forelse ($client->users as $clientUser)
                <div wire:key="summary-user-{{ $clientUser->id }}" class="flex items-center gap-2 text-sm text-ink">
                    <x-app.avatar :name="$clientUser->name" class="size-6" />
                    <span class="min-w-0 flex-1 truncate">{{ $clientUser->name }}</span>
                </div>
            @empty
                <p class="text-sm text-ink-subtle">Sin usuarios cliente.</p>
            @endforelse
        </section>

        <section class="space-y-2">
            <h3 class="text-xs font-medium text-ink-muted">Documentación reciente</h3>
            @forelse ($pages as $page)
                <a href="{{ route('pages.show', $page) }}" wire:navigate wire:key="summary-page-{{ $page->id }}"
                   class="flex items-center gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-hover">
                    <x-ui.item-icon :value="$page->icon" fallback="📄" />
                    <span class="min-w-0 flex-1 truncate text-ink">{{ $page->title }}</span>
                    <span class="shrink-0 truncate text-xs text-ink-muted">{{ $page->project?->name ?? 'Wiki propia' }}</span>
                </a>
            @empty
                <p class="text-sm text-ink-subtle">Sin páginas todavía.</p>
            @endforelse
        </section>
    </div>
</div>
