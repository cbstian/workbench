<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Picks the wiki (a project's, an organization's or the workspace's) and
 * authorizes it the way the web wiki does: `viewProjectWiki`,
 * `viewClientWiki` or `viewWorkspaceWiki`.
 *
 * @mixin WorkbenchTool
 */
trait ResolvesWiki
{
    /**
     * The wiki named by a project UUID or an organization name/UUID; with
     * neither, the workspace wiki.
     *
     * @return array{0: Project|null, 1: Client|null}
     */
    protected function resolveWiki(?string $projectUuid, ?string $organization): array
    {
        if ($projectUuid !== null && $organization !== null) {
            throw new ToolError('Indica project o organization, no ambos: una página está en la wiki de un proyecto o en la de una organización.');
        }

        if ($organization !== null) {
            return [null, $this->wikiOrganization($organization)];
        }

        return [$this->wikiProject($projectUuid), null];
    }

    /**
     * The wiki holding an existing page, authorized as when it is named.
     *
     * @return array{0: Project|null, 1: Client|null}
     */
    protected function wikiOf(Page $page): array
    {
        if ($page->client_id !== null) {
            return [null, $this->wikiOrganization($page->client->uuid)];
        }

        return [$this->wikiProject($page->project?->uuid), null];
    }

    protected function wikiOrganization(string $nameOrUuid): Client
    {
        $client = $this->findClient($nameOrUuid);
        $this->authorize('viewClientWiki', [Page::class, $client], 'La wiki de una organización solo está disponible para el Super admin.');

        return $client;
    }

    protected function wikiProject(?string $projectUuid): ?Project
    {
        if ($projectUuid === null) {
            $this->authorize('viewWorkspaceWiki', [Page::class, $this->workspace()], 'La wiki del espacio de trabajo solo está disponible para el Super admin. Indica un proyecto.');

            return null;
        }

        $project = $this->findProject($projectUuid);
        $this->authorize('viewProjectWiki', [Page::class, $project], 'No tienes acceso a la wiki de este proyecto.');

        return $project;
    }

    /**
     * Pages of the wiki whose ancestors are all out of the trash, keyed by id
     * and in tree order.
     *
     * @return Collection<int, Page>
     */
    protected function activeTree(?Project $project, ?Client $client = null): Collection
    {
        $pages = Page::query()
            ->inWiki($this->workspace(), $project, $client)
            ->orderBy('position')
            ->get(['id', 'uuid', 'parent_id', 'title', 'icon', 'position', 'is_visible_to_client', 'updated_at'])
            ->keyBy('id');

        $active = collect();
        $visit = function (?int $parentId) use (&$visit, $pages, $active): void {
            foreach ($pages->where('parent_id', $parentId) as $page) {
                $active->put($page->id, $page);
                $visit($page->id);
            }
        };
        $visit(null);

        return $active;
    }
}
