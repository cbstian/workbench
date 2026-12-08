<?php

namespace App\Livewire\Concerns;

use App\Models\Client;
use App\Models\Page;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Documentation of an organization (client) for its summary: the pages of
 * its own wiki and those of the project wikis the user may open. Pages in
 * the trash, or under a trashed page, are left out.
 */
trait SummarizesClient
{
    /**
     * Last edited pages of the organization's wiki and of its projects' wikis.
     *
     * @return Collection<int, Page>
     */
    protected function recentClientPages(Client $client, int $limit = 5): Collection
    {
        return $this->activeClientPages($client)
            ->sortByDesc('updated_at')
            ->take($limit)
            ->values();
    }

    /**
     * The organization's projects whose wiki the user may open, each with its
     * active pages (optionally filtered by title) in tree order.
     *
     * @return Collection<int, Project>
     */
    protected function clientProjectPages(Client $client, string $search = ''): Collection
    {
        $pages = $this->activeClientPages($client)
            ->whereNotNull('project_id')
            ->when($search !== '', fn (Collection $pages) => $pages->filter(
                fn (Page $page): bool => str_contains(mb_strtolower($page->title), mb_strtolower($search)),
            ))
            ->groupBy('project_id');

        return $this->reachableWikiProjects($client)
            ->each(fn (Project $project) => $project->setRelation('pages', new Collection($pages->get($project->id, collect())->all())));
    }

    /**
     * Active pages of the organization's wiki and of its reachable project
     * wikis, sorted by depth-first tree order and carrying a `depth`.
     *
     * @return Collection<int, Page>
     */
    protected function activeClientPages(Client $client): Collection
    {
        $projects = $this->reachableWikiProjects($client)->keyBy('id');

        $pages = Page::withTrashed()
            ->where('workspace_id', $client->workspace_id)
            ->where(fn (Builder $query) => $query
                ->where('client_id', $client->id)
                ->when($projects->isNotEmpty(), fn (Builder $query) => $query->orWhereIn('project_id', $projects->keys()->all())))
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'uuid', 'workspace_id', 'project_id', 'client_id', 'parent_id', 'title', 'icon', 'position', 'updated_at', 'deleted_at']);

        $byParent = $pages->groupBy(fn (Page $page): string => (string) ($page->parent_id ?? 'root'));
        $active = new Collection;

        $walk = function (string $parentKey, int $depth) use (&$walk, $byParent, $active, $projects, $client): void {
            foreach ($byParent->get($parentKey, []) as $page) {
                if ($page->trashed()) {
                    continue;
                }

                $page->setAttribute('depth', $depth);
                $page->setRelation('project', $page->project_id !== null ? $projects->get($page->project_id) : null);
                $page->setRelation('client', $page->client_id !== null ? $client : null);
                $active->push($page);
                $walk((string) $page->id, $depth + 1);
            }
        };

        $walk('root', 0);

        return $active;
    }

    /**
     * The organization's projects whose wiki the user may open, by name.
     *
     * @return Collection<int, Project>
     */
    private function reachableWikiProjects(Client $client): Collection
    {
        return $client->projects()
            ->with('workspace')
            ->orderBy('name')
            ->get(['id', 'uuid', 'workspace_id', 'client_id', 'name', 'icon'])
            ->filter(fn (Project $project): bool => auth()->user()->can('viewProjectWiki', [Page::class, $project]))
            ->values();
    }
}
