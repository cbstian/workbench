<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lista las páginas de una wiki: la de un proyecto, o la del espacio de trabajo si no indicas proyecto (solo el Super admin la ve). Devuelve el árbol plano con el padre de cada página.')]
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
                'updated_at' => $page->updated_at?->toIso8601String(),
            ])->all(),
        ]);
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
