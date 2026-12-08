<?php

namespace App\Mcp\Tools;

use App\Actions\Wiki\UpdatePage;
use App\Rules\ItemIconValue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Edita una página de wiki: título, icono, contenido en Markdown y visibilidad para el cliente. Solo cambian los campos que envíes; para vaciar icono o contenido envía null. En una página de proyecto usa is_visible_to_client; en la wiki del espacio, shared_with_clients (reemplaza la lista). La respuesta avisa si una página padre o el proyecto impiden que el cliente la vea. No mueve la página ni cambia sus etiquetas.')]
class UpdateWikiPageTool extends WorkbenchTool
{
    use HandlesPageVisibility;

    public function handle(Request $request, UpdatePage $updatePage): Response
    {
        $validated = $request->validate([
            'page' => ['required', 'string'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'icon' => ['sometimes', 'nullable', 'string', new ItemIconValue],
            'body' => ['sometimes', 'nullable', 'string', 'max:200000'],
            ...$this->visibilityRules(),
        ], attributes: [
            'page' => 'página',
            'title' => 'título',
            'icon' => 'icono',
            'body' => 'contenido',
            ...$this->visibilityAttributes(),
        ]);

        $page = $this->findPage($validated['page']);
        $this->authorize('update', $page, 'No tienes permiso para editar esta página.');

        $sent = fn (string $key): bool => array_key_exists($key, $request->all());
        [$isVisible, $clientIds] = $this->requestedVisibility($request, $validated, $page->project, (bool) $page->is_visible_to_client, $page->client);

        $updatePage->handle(
            $page,
            $this->user(),
            [
                'title' => isset($validated['title']) ? trim($validated['title']) : $page->title,
                'icon' => $sent('icon') ? (filled($validated['icon'] ?? null) ? $validated['icon'] : null) : $page->icon,
                'body' => $sent('body') ? (filled($validated['body'] ?? null) ? $validated['body'] : null) : $page->body,
                'is_visible_to_client' => $isVisible,
                'parent_id' => $page->parent_id,
            ],
            $page->labels()->pluck('wiki_labels.id')->map(fn ($id): int => (int) $id)->all(),
            $clientIds,
        );

        $page->refresh();

        return Response::json([
            'uuid' => $page->uuid,
            'title' => $page->title,
            'icon' => $page->icon,
            'project' => $page->project ? ['uuid' => $page->project->uuid, 'name' => $page->project->name] : null,
            'organization' => $page->client ? ['uuid' => $page->client->uuid, 'name' => $page->client->name] : null,
            'parent_page' => $page->parent?->uuid,
            ...$this->visibilitySummary($page),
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
            'title' => $schema->string()->description('Nuevo título.'),
            'icon' => $schema->string()->description('Emoji, o icono SVG "si:<slug>" o "tabler:<nombre>"; null lo quita.'),
            'body' => $schema->string()->description('Contenido completo en Markdown (reemplaza el actual); null lo vacía.'),
            ...$this->visibilitySchema($schema),
        ];
    }
}
