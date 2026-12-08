<?php

namespace App\Models;

use App\Enums\ProjectState;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Concerns\TracksDeleter;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A client inside a workspace. Projects are optional (RN-12).
 *
 * @property int $id
 * @property string $uuid
 * @property int $workspace_id
 * @property string $name
 * @property string|null $description
 * @property string|null $logo_path
 * @property string|null $icon
 * @property string|null $color
 * @property int $created_by_id
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by_id
 */
#[Fillable(['workspace_id', 'name', 'description', 'logo_path', 'icon', 'color', 'created_by_id'])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes, TracksDeleter;

    /**
     * Load what the summary reads: projects with their root-task counts,
     * active users and the number of pages in the organization's own wiki.
     *
     * @param  Builder<Client>  $query
     */
    public function scopeWithSummary(Builder $query): void
    {
        $query->withCount(['projects', 'users', 'pages'])
            ->with([
                'projects' => fn ($query) => $query
                    ->select(['id', 'uuid', 'workspace_id', 'client_id', 'name', 'icon', 'due_on', 'paused_at', 'is_visible_to_client'])
                    ->withTaskCounts()
                    ->orderBy('name'),
                'users' => fn ($query) => $query->whereNull('users.deactivated_at')->orderBy('users.name'),
            ]);
    }

    /**
     * Progress over the organization's projects, from the counts loaded by
     * withSummary(): root tasks, closed and overdue ones, and projects per state.
     *
     * @return array{projects: int, tasks: int, closed: int, open: int, overdue: int, percent: int|null, states: array<string, int>}
     */
    public function progressSummary(): array
    {
        $projects = $this->projects;
        $tasks = (int) $projects->sum('tasks_count');
        $closed = (int) $projects->sum('closed_tasks_count');
        $states = [];

        foreach (ProjectState::cases() as $state) {
            $count = $projects->filter(fn (Project $project): bool => $project->state() === $state)->count();

            if ($count > 0) {
                $states[$state->value] = $count;
            }
        }

        return [
            'projects' => $projects->count(),
            'tasks' => $tasks,
            'closed' => $closed,
            'open' => $tasks - $closed,
            'overdue' => (int) $projects->sum('open_overdue_tasks_count'),
            'percent' => $tasks > 0 ? (int) round($closed / $tasks * 100) : null,
            'states' => $states,
        ];
    }

    /**
     * Public URL of the logo, or null when the client has none.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path !== null ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Client users linked to this client. A user may belong to several clients.
     *
     * @return BelongsToMany<User, $this, ClientMember>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_user')->using(ClientMember::class);
    }

    /**
     * Pages of the organization's own wiki.
     *
     * @return HasMany<Page, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }
}
