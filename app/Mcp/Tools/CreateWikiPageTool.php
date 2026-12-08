<?php

namespace App\Mcp\Tools;

use App\Actions\Wiki\CreatePage;
use App\Rules\ItemIconValue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea una página de wiki con contenido en Markdown, en la wiki de un proyecto o en la del espacio de trabajo (solo Super admin). Con parent_page se crea como subpágina. Nace oculta para los clientes salvo que indiques is_visible_to_client (página de proyecto) o shared_with_clients (wiki del espacio); la respuesta avisa si una página padre impide que el cliente la vea.')]
class CreateWikiPageTool extends WorkbenchTool
{
    use HandlesPageVisibility, ResolvesWiki;

    public function handle(Request $request, CreatePage $createPage): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string'],
            'parent_page' => ['nullable', 'string'],
            'title' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', new ItemIconValue],
            'body' => ['nullable', 'string', 'max:200000'],
            ...$this->visibilityRules(),
        ], attributes: [
            ...$this->visibilityAttributes(),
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

            if (! $this->activeTree($project, $parent->client)->has($parent->id)) {
                throw new ToolError('La página padre está en la papelera o bajo una página eliminada.');
            }
        }

        [$isVisible, $clientIds] = $this->requestedVisibility($request, $validated, $project, false, $parent?->client);

        $page = $createPage->handle(
            $this->workspace(),
            $project,
            $this->user(),
            [
                'title' => trim($validated['title']),
                'icon' => filled($validated['icon'] ?? null) ? $validated['icon'] : null,
                'body' => filled($validated['body'] ?? null) ? $validated['body'] : null,
                'is_visible_to_client' => $isVisible,
            ],
            $parent,
            $clientIds ?? [],
            $parent?->client,
        );

        return Response::json([
            'uuid' => $page->uuid,
            'title' => $page->title,
            ...$this->visibilitySummary($page),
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
            'icon' => $schema->string()->description('Opcional: emoji, o icono SVG "si:<slug>" (logo, p. ej. si:postgresql) o "tabler:<nombre>" (p. ej. tabler:book).'),
            'body' => $schema->string()->description('Contenido en Markdown.'),
            ...$this->visibilitySchema($schema),
        ];
    }
}
