<?php

namespace App\Mcp\Tools;

use App\Actions\Wiki\CreatePage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea una página de wiki con contenido en Markdown, en la wiki de un proyecto o en la del espacio de trabajo (solo Super admin). Con parent_page se crea como subpágina.')]
class CreateWikiPageTool extends WorkbenchTool
{
    use ResolvesWiki;

    public function handle(Request $request, CreatePage $createPage): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string'],
            'parent_page' => ['nullable', 'string'],
            'title' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:32'],
            'body' => ['nullable', 'string', 'max:200000'],
        ], attributes: [
            'project' => 'proyecto',
            'parent_page' => 'página padre',
            'title' => 'título',
            'icon' => 'icono',
            'body' => 'contenido',
        ]);

        $parent = isset($validated['parent_page']) ? $this->findPage($validated['parent_page']) : null;
        $project = $parent !== null ? $parent->project : $this->wikiProject($validated['project'] ?? null);

        if ($parent !== null) {
            $this->wikiProject($parent->project?->uuid);

            if (! $this->activeTree($project)->has($parent->id)) {
                throw new ToolError('La página padre está en la papelera o bajo una página eliminada.');
            }
        }

        $page = $createPage->handle(
            $this->workspace(),
            $project,
            $this->user(),
            [
                'title' => trim($validated['title']),
                'icon' => filled($validated['icon'] ?? null) ? $validated['icon'] : null,
                'body' => filled($validated['body'] ?? null) ? $validated['body'] : null,
            ],
            $parent,
        );

        return Response::json([
            'uuid' => $page->uuid,
            'title' => $page->title,
            'url' => route('pages.show', $page),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('UUID del proyecto. Si se omite (y no hay parent_page), se usa la wiki del espacio de trabajo.'),
            'parent_page' => $schema->string()->description('UUID de la página padre; la nueva página queda en su misma wiki.'),
            'title' => $schema->string()->description('Título de la página.')->required(),
            'icon' => $schema->string()->description('Emoji opcional.'),
            'body' => $schema->string()->description('Contenido en Markdown.'),
        ];
    }
}
