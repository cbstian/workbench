<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Picks the wiki (a project's or the workspace's) and authorizes it the way
 * the web wiki does: `viewProjectWiki` or `viewWorkspaceWiki`.
 *
 * @mixin WorkbenchTool
 */
trait ResolvesWiki
{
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
