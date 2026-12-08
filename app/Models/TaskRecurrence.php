<?php

namespace App\Models;

use App\Enums\MonthlyRecurrenceMode;
use App\Enums\RecurrenceFrequency;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Concerns\InheritsWorkspace;
use App\Models\Concerns\TracksDeleter;
use App\Support\RecurrenceSchedule;
use Database\Factories\TaskRecurrenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A recurring task series: the template of a task and the rule that repeats it.
 *
 * The scheduler (tasks:generate-recurring) creates one task per occurrence
 * date. Editing the series changes only the occurrences still to come.
 *
 * @property int $id
 * @property string $uuid
 * @property int $workspace_id
 * @property int $project_id
 * @property int $status_id
 * @property int $priority_id
 * @property string $name
 * @property string|null $description
 * @property list<int> $assignee_ids
 * @property list<int> $label_ids
 * @property list<string> $subtask_names
 * @property int $duration_days
 * @property RecurrenceFrequency $frequency
 * @property int $interval
 * @property list<int> $weekdays
 * @property MonthlyRecurrenceMode|null $monthly_mode
 * @property int|null $month_day
 * @property int|null $week_of_month
 * @property int|null $weekday
 * @property Carbon $starts_on
 * @property Carbon|null $until_on
 * @property int|null $max_occurrences
 * @property int $occurrences_count
 * @property int $lead_days
 * @property Carbon|null $last_occurrence_on
 * @property Carbon|null $next_occurrence_on
 * @property Carbon|null $paused_at
 * @property int $created_by_id
 * @property Carbon|null $deleted_at
 * @property int|null $deleted_by_id
 */
#[Fillable([
    'project_id',
    'status_id',
    'priority_id',
    'name',
    'description',
    'assignee_ids',
    'label_ids',
    'subtask_names',
    'duration_days',
    'frequency',
    'interval',
    'weekdays',
    'monthly_mode',
    'month_day',
    'week_of_month',
    'weekday',
    'starts_on',
    'until_on',
    'max_occurrences',
    'lead_days',
    'created_by_id',
])]
class TaskRecurrence extends Model
{
    /** @use HasFactory<TaskRecurrenceFactory> */
    use HasFactory, HasPublicUuid, InheritsWorkspace, SoftDeletes, TracksDeleter;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assignee_ids' => 'array',
            'label_ids' => 'array',
            'subtask_names' => 'array',
            'weekdays' => 'array',
            'frequency' => RecurrenceFrequency::class,
            'monthly_mode' => MonthlyRecurrenceMode::class,
            'duration_days' => 'integer',
            'interval' => 'integer',
            'month_day' => 'integer',
            'week_of_month' => 'integer',
            'weekday' => 'integer',
            'max_occurrences' => 'integer',
            'occurrences_count' => 'integer',
            'lead_days' => 'integer',
            'starts_on' => 'date',
            'until_on' => 'date',
            'last_occurrence_on' => 'date',
            'next_occurrence_on' => 'date',
            'paused_at' => 'datetime',
        ];
    }

    protected function inheritedWorkspaceId(): ?int
    {
        return Project::withTrashed()->whereKey($this->project_id)->value('workspace_id');
    }

    /**
     * Active series whose next occurrence must be created by $today, counting
     * the days it is created in advance.
     *
     * @param  Builder<TaskRecurrence>  $query
     */
    public function scopeDue(Builder $query, string $today): void
    {
        $query->whereNull('paused_at')
            ->whereNotNull('next_occurrence_on')
            ->whereRaw('next_occurrence_on - lead_days <= ?::date', [$today]);
    }

    /**
     * The date rule of this series.
     */
    public function schedule(): RecurrenceSchedule
    {
        return RecurrenceSchedule::fromRecurrence($this);
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    /**
     * Whether no occurrence is left to create.
     */
    public function isFinished(): bool
    {
        return $this->next_occurrence_on === null;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<ProjectStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(ProjectStatus::class, 'status_id');
    }

    /**
     * @return BelongsTo<ProjectPriority, $this>
     */
    public function priority(): BelongsTo
    {
        return $this->belongsTo(ProjectPriority::class, 'priority_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Tasks generated by this series, one per occurrence date.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'recurrence_id');
    }
}
