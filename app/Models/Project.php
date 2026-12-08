<?php

namespace App\Models;

use App\Enums\ProjectPriorityLevel;
use App\Enums\ProjectState;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Concerns\TracksDeleter;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A unit of work with name, description and icon (docs/flujo-canonico.md, RN-13).
 *
 * Soft deletes back the trash bin described in RN-19.
 *
 * @property int $id
 * @property string $uuid
 * @property int $workspace_id
 * @property int|null $client_id
 * @property string $name
 * @property string|null $description
 * @property string|null $icon
 * @property ProjectPriorityLevel $priority
 * @property Carbon|null $due_on
 * @property Carbon|null $paused_at
 * @property int|null $paused_by_id
 * @property int $board_position
 * @property bool $is_visible_to_client
 * @property int $created_by_id
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by_id
 */
#[Fillable(['workspace_id', 'client_id', 'name', 'description', 'icon', 'is_visible_to_client', 'priority', 'due_on', 'created_by_id'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes, TracksDeleter;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'priority' => 'none',
    ];

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            if ($project->board_position === null) {
                $max = static::withTrashed()
                    ->where('workspace_id', $project->workspace_id)
                    ->max('board_position');

                $project->board_position = ((int) $max) + 1024;
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_visible_to_client' => 'boolean',
            'priority' => ProjectPriorityLevel::class,
            'due_on' => 'date',
            'paused_at' => 'datetime',
            'board_position' => 'integer',
        ];
    }

    /**
     * Whether the project is paused. Pausing is reversible and is not archiving.
     */
    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    /**
     * A project is overdue when its due date is before today and it is not paused.
     *
     * Today follows the application timezone (America/Santiago).
     */
    public function isOverdue(): bool
    {
        return $this->due_on !== null
            && ! $this->isPaused()
            && $this->due_on->toDateString() < today()->toDateString();
    }

    /**
     * Overall state: paused, overdue, without tasks, completed or in progress.
     *
     * Needs the tasks_count and closed_tasks_count aggregates (root tasks)
     * loaded with withCount().
     */
    public function state(): ProjectState
    {
        $total = (int) $this->getAttribute('tasks_count');
        $closed = (int) $this->getAttribute('closed_tasks_count');

        return match (true) {
            $this->isPaused() => ProjectState::Paused,
            $this->isOverdue() => ProjectState::Overdue,
            $total === 0 => ProjectState::Empty,
            $closed >= $total => ProjectState::Completed,
            default => ProjectState::Active,
        };
    }

    /**
     * Adds the root task aggregates state() and the projects list read.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeWithTaskCounts(Builder $query): void
    {
        $query->withCount([
            'rootTasks as tasks_count',
            'rootTasks as closed_tasks_count' => fn (Builder $query) => $query->whereNotNull('completed_at'),
            'rootTasks as open_overdue_tasks_count' => fn (Builder $query) => $query->openPastDue(),
        ]);
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Super admin who created the project (RN-13).
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Admins and members assigned to this project.
     *
     * @return BelongsToMany<User, $this, ProjectMember>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user')->using(ProjectMember::class);
    }

    /**
     * @return HasMany<ProjectStatus, $this>
     */
    public function statuses(): HasMany
    {
        return $this->hasMany(ProjectStatus::class)->orderBy('position');
    }

    /**
     * @return HasMany<ProjectPriority, $this>
     */
    public function priorities(): HasMany
    {
        return $this->hasMany(ProjectPriority::class)->orderBy('position');
    }

    /**
     * Status applied to a new task.
     *
     * @return HasOne<ProjectStatus, $this>
     */
    public function initialStatus(): HasOne
    {
        return $this->hasOne(ProjectStatus::class)->where('is_initial', true);
    }

    /**
     * Priority applied to a new task.
     *
     * @return HasOne<ProjectPriority, $this>
     */
    public function initialPriority(): HasOne
    {
        return $this->hasOne(ProjectPriority::class)->where('is_initial', true);
    }

    /**
     * @return HasMany<TaskLabel, $this>
     */
    public function taskLabels(): HasMany
    {
        return $this->hasMany(TaskLabel::class);
    }

    /**
     * Recurring task series of this project.
     *
     * @return HasMany<TaskRecurrence, $this>
     */
    public function taskRecurrences(): HasMany
    {
        return $this->hasMany(TaskRecurrence::class);
    }

    /**
     * Tasks and subtasks of this project.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Tasks that are not subtasks.
     *
     * @return HasMany<Task, $this>
     */
    public function rootTasks(): HasMany
    {
        return $this->hasMany(Task::class)->whereNull('parent_id');
    }

    /**
     * @return HasMany<Page, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /**
     * Users who hid this project on their own board.
     *
     * @return HasMany<BoardProjectHide, $this>
     */
    public function boardHides(): HasMany
    {
        return $this->hasMany(BoardProjectHide::class);
    }

    /**
     * User who paused the project, when it is paused.
     *
     * @return BelongsTo<User, $this>
     */
    public function pauser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paused_by_id');
    }

    /**
     * Projects of the workspace the user may open: all of them for its super
     * admin, only the assigned ones for admins and members (RN-21), none for
     * client users (RN-04).
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, Workspace $workspace): void
    {
        $query->where('projects.workspace_id', $workspace->id);

        if (! $user->ownsWorkspace($workspace)) {
            $query->whereHas('members', fn (Builder $query) => $query->whereKey($user->id));
        }
    }

    /**
     * Projects a client user sees in their portal (RN-05, P-06): those of
     * their clients in the workspace that are marked visible to the client.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleToClient(Builder $query, User $user, Workspace $workspace): void
    {
        $query->where('projects.workspace_id', $workspace->id)
            ->where('projects.is_visible_to_client', true)
            ->whereIn('projects.client_id', $user->clients()->where('clients.workspace_id', $workspace->id)->select('clients.id'));
    }

    /**
     * Filter projects whose name or description contains the given term.
     *
     * @param  Builder<Project>  $query
     */
    /**
     * Shared board order: position, then name.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeOnBoard(Builder $query): void
    {
        $query->orderBy('board_position')->orderBy('name');
    }

    /**
     * @param  Builder<Project>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $query->when(filled($term), function (Builder $query) use ($term): void {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $term).'%';

            $query->where(function (Builder $query) use ($like): void {
                $query->whereLike('name', $like)->orWhereLike('description', $like);
            });
        });
    }
}
