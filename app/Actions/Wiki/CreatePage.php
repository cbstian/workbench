<?php

namespace App\Actions\Wiki;

use App\Enums\PageActivityEvent;
use App\Models\Page;
use App\Models\PageActivity;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates a page in the workspace wiki (no project) or in a project wiki,
 * optionally under a parent of the same wiki, last among its siblings (F-09).
 *
 * It starts hidden from client users unless `is_visible_to_client` is given
 * (project pages) or it is shared with clients (workspace-wiki pages, where
 * the flag follows the sharing, as in the page editor).
 */
class CreatePage
{
    /**
     * @param  array{title: string, icon?: string|null, body?: string|null, is_visible_to_client?: bool}  $attributes
     * @param  list<int>  $clientIds  Clients a workspace-wiki page is shared with; ignored for project pages.
     */
    public function handle(Workspace $workspace, ?Project $project, User $actor, array $attributes, ?Page $parent = null, array $clientIds = []): Page
    {
        if ($parent !== null && ($parent->workspace_id !== $workspace->id || $parent->project_id !== $project?->id)) {
            throw new InvalidArgumentException('A subpage belongs to the same wiki as its parent.');
        }

        $clientIds = $project === null ? array_values(array_unique($clientIds)) : [];
        $isVisible = $project === null ? $clientIds !== [] : (bool) ($attributes['is_visible_to_client'] ?? false);

        return DB::transaction(function () use ($workspace, $project, $actor, $attributes, $parent, $clientIds, $isVisible): Page {
            $position = (int) Page::withTrashed()
                ->inWiki($workspace, $project)
                ->where('parent_id', $parent?->id)
                ->max('position') + 1024;

            $page = Page::query()->create([
                'workspace_id' => $workspace->id,
                'project_id' => $project?->id,
                'parent_id' => $parent?->id,
                'title' => $attributes['title'],
                'icon' => $attributes['icon'] ?? null,
                'body' => $attributes['body'] ?? null,
                'is_visible_to_client' => $isVisible,
                'position' => $position,
                'created_by_id' => $actor->id,
                'updated_by_id' => $actor->id,
            ]);

            if ($clientIds !== []) {
                $page->clients()->sync($clientIds);
            }

            PageActivity::record($page, $actor, PageActivityEvent::Created);

            return $page;
        });
    }
}
