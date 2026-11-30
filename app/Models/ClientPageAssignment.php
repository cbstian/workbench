<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A workspace-wiki page shared with one client of the same workspace.
 *
 * `workspace_id` is copied from the Page so the composite foreign keys can check it.
 *
 * @property int $workspace_id
 */
class ClientPageAssignment extends Pivot
{
    protected $table = 'client_page';

    protected static function booted(): void
    {
        static::creating(function (self $pivot): void {
            $pivot->workspace_id ??= Page::withTrashed()->whereKey($pivot->page_id)->value('workspace_id');
        });
    }
}
