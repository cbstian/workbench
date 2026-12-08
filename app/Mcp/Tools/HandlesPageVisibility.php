<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;

/**
 * Client visibility of wiki pages, with the rules of the page editor and the
 * portal (App\Support\ClientPortal, docs/permisos.md):
 *
 * - Project pages: `is_visible_to_client`. The project's client sees the page
 *   only if every parent page is visible too and the project is visible to
 *   its client.
 * - Organization pages: `is_visible_to_client`. The organization's client
 *   users see the page only if every parent page is visible too.
 * - Workspace-wiki pages: shared with specific clients («Compartida con»); the
 *   flag follows the sharing. A client sees it only if every parent page is
 *   shared with that client too.
 *
 * Whoever may edit the page (PagePolicy::update) may change its visibility,
 * as in the web editor.
 *
 * @mixin WorkbenchTool
 */
trait HandlesPageVisibility
{
    /**
     * @return array<string, list<string>>
     */
    protected function visibilityRules(): array
    {
        return [
            'is_visible_to_client' => ['sometimes', 'boolean'],
            'shared_with_clients' => ['sometimes', 'array'],
            'shared_with_clients.*' => ['string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function visibilityAttributes(): array
    {
        return [
            'is_visible_to_client' => 'visible para el cliente',
            'shared_with_clients' => 'compartida con',
            'shared_with_clients.*' => 'cliente',
        ];
    }

    /**
     * @return array<string, Type>
     */
    protected function visibilitySchema(JsonSchema $schema): array
    {
        return [
            'is_visible_to_client' => $schema->boolean()->description('Páginas de proyecto u organización: si el cliente del proyecto, o los usuarios de la organización, la ven en su portal (por defecto false). Solo se ve si sus páginas padre también son visibles y, en un proyecto, si el proyecto es visible para el cliente. En la wiki del espacio, false deja de compartirla con todos.'),
            'shared_with_clients' => $schema->array()->items($schema->string())->description('Solo páginas de la wiki del espacio: clientes (nombre o UUID) con los que se comparte; reemplaza la lista. [] deja de compartirla. Cada cliente la ve solo si sus páginas padre también están compartidas con él.'),
        ];
    }

    /**
     * Visibility to save from the request: the flag and, for a workspace-wiki
     * page, its clients (null keeps them). Unsent fields keep $current.
     * Project and organization pages only use the flag.
     *
     * @param  array<string, mixed>  $validated
     * @return array{0: bool, 1: list<int>|null}
     */
    protected function requestedVisibility(Request $request, array $validated, ?Project $project, bool $current, ?Client $organization = null): array
    {
        $sentFlag = array_key_exists('is_visible_to_client', $request->all());
        $sentClients = array_key_exists('shared_with_clients', $request->all());

        if ($project !== null || $organization !== null) {
            if ($sentClients) {
                throw new ToolError($project !== null
                    ? 'shared_with_clients solo aplica a la wiki del espacio. En una página de proyecto usa is_visible_to_client: la ve el cliente del proyecto.'
                    : 'shared_with_clients solo aplica a la wiki del espacio. En una página de organización usa is_visible_to_client: la ven los usuarios de la organización.');
            }

            return [$sentFlag ? (bool) $validated['is_visible_to_client'] : $current, null];
        }

        if ($sentClients) {
            $clientIds = collect($validated['shared_with_clients'] ?? [])
                ->map(fn (string $client): int => $this->findClient($client)->id)
                ->unique()
                ->values()
                ->all();

            if ($sentFlag && (bool) $validated['is_visible_to_client'] !== ($clientIds !== [])) {
                throw new ToolError('En la wiki del espacio la visibilidad sigue a shared_with_clients: envía solo shared_with_clients (lista vacía para dejar de compartir).');
            }

            return [$clientIds !== [], $clientIds];
        }

        if ($sentFlag) {
            if ((bool) $validated['is_visible_to_client']) {
                throw new ToolError('En la wiki del espacio una página se comparte con clientes específicos: indica shared_with_clients con sus nombres o UUID.');
            }

            return [false, []];
        }

        return [$current, null];
    }

    /**
     * What client users see of the page, with a warning when a parent or the
     * project keeps a page marked visible out of the portal.
     *
     * @return array<string, mixed>
     */
    protected function visibilitySummary(Page $page): array
    {
        $ancestors = $this->ancestorsOf($page);
        $warnings = [];

        if ($page->client_id !== null) {
            $hiddenParents = $ancestors->reject(fn (Page $ancestor): bool => $ancestor->is_visible_to_client);

            if ($page->is_visible_to_client) {
                foreach ($hiddenParents as $parent) {
                    $warnings[] = "La página está marcada visible, pero su página padre «{$parent->title}» ({$parent->uuid}) no lo está: los usuarios de la organización no la verán hasta marcarla visible también.";
                }
            }

            return [
                'is_visible_to_client' => (bool) $page->is_visible_to_client,
                'effectively_visible' => $page->is_visible_to_client && $hiddenParents->isEmpty(),
                'visibility_warnings' => $warnings,
            ];
        }

        if ($page->project_id !== null) {
            $project = $page->project;
            $hiddenParents = $ancestors->reject(fn (Page $ancestor): bool => $ancestor->is_visible_to_client);
            $projectExposed = $project->is_visible_to_client && $project->client_id !== null;

            if ($page->is_visible_to_client) {
                foreach ($hiddenParents as $parent) {
                    $warnings[] = "La página está marcada visible, pero su página padre «{$parent->title}» ({$parent->uuid}) no lo está: el cliente no la verá hasta marcarla visible también.";
                }

                if ($project->client_id === null) {
                    $warnings[] = "El proyecto «{$project->name}» no tiene cliente: nadie la ve en el portal.";
                } elseif (! $project->is_visible_to_client) {
                    $warnings[] = "El proyecto «{$project->name}» no es visible para el cliente: actívalo con update-project (is_visible_to_client) para que la vea.";
                }
            }

            return [
                'is_visible_to_client' => (bool) $page->is_visible_to_client,
                'effectively_visible' => $page->is_visible_to_client && $hiddenParents->isEmpty() && $projectExposed,
                'visibility_warnings' => $warnings,
            ];
        }

        $clients = $page->clients()->orderBy('name')->get(['clients.id', 'clients.uuid', 'clients.name']);
        $seenBy = [];

        foreach ($clients as $client) {
            $missing = $ancestors->reject(fn (Page $ancestor): bool => $ancestor->is_visible_to_client
                && $ancestor->clients->contains('id', $client->id));

            foreach ($missing as $parent) {
                $warnings[] = "La página está compartida con «{$client->name}», pero su página padre «{$parent->title}» ({$parent->uuid}) no: ese cliente no la verá hasta compartir también la página padre.";
            }

            if ($missing->isEmpty()) {
                $seenBy[] = $client->name;
            }
        }

        return [
            'is_visible_to_client' => (bool) $page->is_visible_to_client,
            'shared_with_clients' => $clients->map(fn (Client $client): array => ['uuid' => $client->uuid, 'name' => $client->name])->all(),
            'effectively_visible' => $seenBy !== [],
            'visible_to_clients' => $seenBy,
            'visibility_warnings' => $warnings,
        ];
    }

    /**
     * Parent pages, nearest first, with their clients.
     *
     * @return Collection<int, Page>
     */
    private function ancestorsOf(Page $page): Collection
    {
        $ancestors = collect();
        $parentId = $page->parent_id;

        while ($parentId !== null && ! $ancestors->has($parentId)) {
            $parent = Page::query()->with('clients:clients.id')->find($parentId, ['id', 'uuid', 'parent_id', 'title', 'is_visible_to_client']);

            if ($parent === null) {
                break;
            }

            $ancestors->put($parent->id, $parent);
            $parentId = $parent->parent_id;
        }

        return $ancestors->values();
    }
}
