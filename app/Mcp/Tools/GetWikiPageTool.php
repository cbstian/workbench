<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lee una página de wiki: título y contenido en Markdown, con sus subpáginas y su visibilidad para el cliente (en la wiki del espacio, con qué clientes está compartida), con avisos si una página padre impide que el cliente la vea. Úsala antes de editar una página, para no pisar su contenido.')]
class GetWikiPageTool extends WorkbenchTool
{
    use HandlesPageVisibility;

    public function handle(Request $request): Response
    {
        $validated = $request->validate(['page' => ['required', 'string']], attributes: ['page' => 'página']);

        $page = $this->findPage($validated['page']);

        return Response::json([
            'uuid' => $page->uuid,
            'title' => $page->title,
            'icon' => $page->icon,
            'project' => $page->project ? ['uuid' => $page->project->uuid, 'name' => $page->project->name] : null,
            'organization' => $page->client ? ['uuid' => $page->client->uuid, 'name' => $page->client->name] : null,
            'parent_page' => $page->parent?->uuid,
            'body' => $page->body,
            ...$this->visibilitySummary($page),
            'children' => $page->children()->get(['uuid', 'title'])->map(fn ($child): array => ['uuid' => $child->uuid, 'title' => $child->title])->all(),
            'updated_at' => $page->updated_at?->toIso8601String(),
            'url' => route('pages.show', $page),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string()->description('UUID de la página.')->required(),
        ];
    }
}
