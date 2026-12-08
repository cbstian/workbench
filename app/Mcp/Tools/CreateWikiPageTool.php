<?php

namespace App\Mcp\Tools;

use App\Actions\Wiki\CreatePage;
use App\Rules\ItemIconValue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Crea una página de wiki con contenido en Markdown, en la wiki de un proyecto, en la de una organización (organization, solo Super admin) o en la del espacio de trabajo (solo Super admin). Con parent_page se crea como subpágina en la wiki del padre. Nace oculta para los clientes salvo que indiques is_visible_to_client (página de proyecto u organización) o shared_with_clients (wiki del espacio); la respuesta avisa si una página padre impide que el cliente la vea.')]
class CreateWikiPageTool extends WorkbenchTool
{
    use HandlesPageVisibility, ResolvesWiki;

    public function handle(Request $request, CreatePage $createPage): Response
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string'],
            'organization' => ['nullable', 'string'],
            'parent_page' => ['nullable', 'string'],
            'title' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', new ItemIconValue],
            'body' => ['nullable', 'string', 'max:200000'],
            ...$this->visibilityRules(),
        ], attributes: [
            ...$this->visibilityAttributes(),
            'project' => 'proyecto',
            'organization' => 'organización',
            'parent_page' => 'página padre',
            'title' => 'título',
            'icon' => 'icono',
            'body' => 'contenido',
        ]);

        $parent = isset($validated['parent_page']) ? $this->findPage($validated['parent_page']) : null;

        [$project, $organization] = $parent !== null
            ? $this->wikiOf($parent)
            : $this->resolveWiki($validated['project'] ?? null, $validated['organization'] ?? null);

        if ($parent !== null && ! $this->activeTree($project, $organization)->has($parent->id)) {
            throw new ToolError('La página padre está en la papelera o bajo una página eliminada.');
        }

        [$isVisible, $clientIds] = $this->requestedVisibility($request, $validated, $project, false, $organization);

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
            $organization,
        );

        return Response::json([
            'uuid' => $page->uuid,
            'title' => $page->title,
            'project' => $project ? ['uuid' => $project->uuid, 'name' => $project->name] : null,
            'organization' => $organization ? ['uuid' => $organization->uuid, 'name' => $organization->name] : null,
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
            'project' => $schema->string()->description('UUID del proyecto. Si se omiten project y organization (y no hay parent_page), se usa la wiki del espacio de trabajo.'),
            'organization' => $schema->string()->description('Nombre o UUID de una organización (client) para crear la página en su wiki propia. No se combina con project.'),
            'parent_page' => $schema->string()->description('UUID de la página padre; la nueva página queda en su misma wiki.'),
            'title' => $schema->string()->description('Título de la página.')->required(),
            'icon' => $schema->string()->description('Opcional: emoji, o icono SVG "si:<slug>" (logo, p. ej. si:postgresql) o "tabler:<nombre>" (p. ej. tabler:book).'),
            'body' => $schema->string()->description('Contenido en Markdown.'),
            ...$this->visibilitySchema($schema),
        ];
    }
}
