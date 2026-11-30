<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lista las páginas de una wiki: la de un proyecto, o la del espacio de trabajo si no indicas proyecto (solo el Super admin la ve). Devuelve el árbol plano con el padre de cada página y su visibilidad para el cliente: is_visible_to_client, effectively_visible (si de verdad la ve, considerando páginas padre y proyecto) y, en la wiki del espacio, shared_with_clients.')]
class ListWikiPagesTool extends WorkbenchTool
{
    use ResolvesWiki;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
        ], attributes: ['project' => 'proyecto']);

        $project = $this->wikiProject($validated['project'] ?? null);
        $search = $validated['search'] ?? null;

        $pages = $this->activeTree($project);
        $effective = $this->effectiveVisibility($pages, $project);

        if ($search !== null) {
            $matching = Page::query()
                ->whereIn('id', $pages->keys())
                ->where(fn ($query) => $query
                    ->whereRaw("search_vector @@ plainto_tsquery('public.es_unaccent', ?)", [$search])
                    ->orWhereLike('title', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%', caseSensitive: false))
                ->pluck('id');

            $pages = $pages->only($matching->all());
        }

        $uuids = Page::query()->whereIn('id', $pages->pluck('parent_id')->filter()->unique())->pluck('uuid', 'id');

        return Response::json([
            'wiki' => $project?->name ?? 'Wiki del espacio: '.$this->workspace()->name,
            'pages' => $pages->values()->map(fn (Page $page): array => [
                'uuid' => $page->uuid,
                'title' => $page->title,
                'icon' => $page->icon,
                'parent_page' => $page->parent_id ? $uuids[$page->parent_id] ?? null : null,
                'is_visible_to_client' => (bool) $page->is_visible_to_client,
                ...($project === null ? ['shared_with_clients' => $page->clients->pluck('name')->sort()->values()->all()] : []),
                'effectively_visible' => $effective[$page->id] ?? false,
                'updated_at' => $page->updated_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /**
     * Whether client users really see each page (ClientPortal rules): a
     * project page needs every parent visible and the project exposed; a
     * workspace page needs a client it is shared with all the way up.
     *
     * @param  Collection<int, Page>  $pages  Active tree in order, parents first.
     * @return array<int, bool>
     */
    private function effectiveVisibility(Collection $pages, ?Project $project): array
    {
        if ($project !== null) {
            $projectExposed = $project->is_visible_to_client && $project->client_id !== null;
            $chain = [];

            foreach ($pages as $page) {
                $chain[$page->id] = $page->is_visible_to_client && ($page->parent_id === null || ($chain[$page->parent_id] ?? false));
            }

            return array_map(fn (bool $visible): bool => $visible && $projectExposed, $chain);
        }

        (new EloquentCollection($pages->values()->all()))->load('clients:clients.id,clients.name');
        $clientsUpTheChain = [];

        foreach ($pages as $page) {
            $own = $page->is_visible_to_client ? $page->clients->modelKeys() : [];
            $clientsUpTheChain[$page->id] = $page->parent_id === null
                ? $own
                : array_values(array_intersect($own, $clientsUpTheChain[$page->parent_id] ?? []));
        }

        return array_map(fn (array $clientIds): bool => $clientIds !== [], $clientsUpTheChain);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto. Si se omite, se usa la wiki del espacio de trabajo.'),
            'search' => $schema->string()->description('Texto a buscar en título y contenido.'),
        ];
    }
}
