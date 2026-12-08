<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A recurring series holds the template of a task (name, description,
     * status, priority, assignees, labels and subtask names) and the rule that
     * repeats it. The scheduler creates one task per occurrence date; each
     * generated task points back to its series with its occurrence date, which
     * is unique so a date is never generated twice. Editing the series only
     * changes the occurrences that are still to come.
     */
    public function up(): void
    {
        Schema::create('task_recurrences', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->default(DB::raw('uuidv7()'));
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('status_id');
            $table->unsignedBigInteger('priority_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->jsonb('assignee_ids')->default('[]');
            $table->jsonb('label_ids')->default('[]');
            $table->jsonb('subtask_names')->default('[]');
            $table->smallInteger('duration_days')->default(0);
            $table->string('frequency', 16);
            $table->smallInteger('interval')->default(1);
            $table->jsonb('weekdays')->default('[]');
            $table->string('monthly_mode', 16)->nullable();
            $table->smallInteger('month_day')->nullable();
            $table->smallInteger('week_of_month')->nullable();
            $table->smallInteger('weekday')->nullable();
            $table->date('starts_on');
            $table->date('until_on')->nullable();
            $table->integer('max_occurrences')->nullable();
            $table->integer('occurrences_count')->default(0);
            $table->smallInteger('lead_days')->default(0);
            $table->date('last_occurrence_on')->nullable();
            $table->date('next_occurrence_on')->nullable();
            $table->timestampTz('paused_at')->nullable();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->unique(['id', 'project_id']);

            $table->foreign(['project_id', 'workspace_id'])
                ->references(['id', 'workspace_id'])->on('projects');
            $table->foreign(['status_id', 'project_id'])
                ->references(['id', 'project_id'])->on('project_statuses');
            $table->foreign(['priority_id', 'project_id'])
                ->references(['id', 'project_id'])->on('project_priorities');
        });

        DB::statement(<<<'SQL'
            alter table task_recurrences
                add constraint task_recurrences_frequency_check check (frequency in ('daily', 'weekly', 'monthly', 'yearly')),
                add constraint task_recurrences_monthly_mode_check check (monthly_mode is null or monthly_mode in ('day_of_month', 'nth_weekday', 'last_day')),
                add constraint task_recurrences_interval_check check (interval between 1 and 365),
                add constraint task_recurrences_duration_check check (duration_days between 0 and 365),
                add constraint task_recurrences_lead_days_check check (lead_days between 0 and 365),
                add constraint task_recurrences_month_day_check check (month_day is null or month_day between 1 and 31),
                add constraint task_recurrences_week_of_month_check check (week_of_month is null or week_of_month in (-1, 1, 2, 3, 4)),
                add constraint task_recurrences_weekday_check check (weekday is null or weekday between 1 and 7),
                add constraint task_recurrences_max_occurrences_check check (max_occurrences is null or max_occurrences >= 1),
                add constraint task_recurrences_until_after_start check (until_on is null or until_on >= starts_on)
            SQL);

        DB::statement('create index task_recurrences_due_index on task_recurrences (next_occurrence_on) where deleted_at is null and paused_at is null and next_occurrence_on is not null');
        DB::statement('create index task_recurrences_project_index on task_recurrences (project_id) where deleted_at is null');

        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('recurrence_id')->nullable();
            $table->date('occurrence_on')->nullable();

            $table->unique(['recurrence_id', 'occurrence_on']);
            $table->foreign(['recurrence_id', 'project_id'])
                ->references(['id', 'project_id'])->on('task_recurrences');
        });

        DB::statement('alter table tasks add constraint tasks_occurrence_needs_recurrence check ((recurrence_id is null) = (occurrence_on is null))');

        DB::statement(<<<'SQL'
            create or replace view trash_items as
            select 'workspace'::text as type, w.id, w.uuid, w.id as workspace_id, null::bigint as project_id,
                   w.name::text as title, w.deleted_at, w.deleted_by_id
            from workspaces w where w.deleted_at is not null
            union all
            select 'client', c.id, c.uuid, c.workspace_id, null,
                   c.name, c.deleted_at, c.deleted_by_id
            from clients c where c.deleted_at is not null
            union all
            select 'project', p.id, p.uuid, p.workspace_id, p.id,
                   p.name, p.deleted_at, p.deleted_by_id
            from projects p where p.deleted_at is not null
            union all
            select 'project_status', s.id, null, p.workspace_id, s.project_id,
                   s.name, s.deleted_at, s.deleted_by_id
            from project_statuses s join projects p on p.id = s.project_id where s.deleted_at is not null
            union all
            select 'project_priority', r.id, null, p.workspace_id, r.project_id,
                   r.name, r.deleted_at, r.deleted_by_id
            from project_priorities r join projects p on p.id = r.project_id where r.deleted_at is not null
            union all
            select 'task_label', l.id, null, p.workspace_id, l.project_id,
                   l.name, l.deleted_at, l.deleted_by_id
            from task_labels l join projects p on p.id = l.project_id where l.deleted_at is not null
            union all
            select 'task', t.id, t.uuid, t.workspace_id, t.project_id,
                   t.name, t.deleted_at, t.deleted_by_id
            from tasks t where t.deleted_at is not null
            union all
            select 'task_recurrence', r.id, r.uuid, r.workspace_id, r.project_id,
                   r.name, r.deleted_at, r.deleted_by_id
            from task_recurrences r where r.deleted_at is not null
            union all
            select 'task_comment', c.id, c.uuid, c.workspace_id, t.project_id,
                   left(regexp_replace(c.body, '@\[[0-9a-fA-F-]{36}\]', '@…', 'g'), 120), c.deleted_at, c.deleted_by_id
            from task_comments c join tasks t on t.id = c.task_id where c.deleted_at is not null
            union all
            select 'task_attachment', a.id, a.uuid, a.workspace_id, t.project_id,
                   a.original_name, a.deleted_at, a.deleted_by_id
            from task_attachments a join tasks t on t.id = a.task_id where a.deleted_at is not null
            union all
            select 'page', g.id, g.uuid, g.workspace_id, g.project_id,
                   g.title, g.deleted_at, g.deleted_by_id
            from pages g where g.deleted_at is not null
            union all
            select 'page_file', f.id, f.uuid, f.workspace_id, g.project_id,
                   f.original_name, f.deleted_at, f.deleted_by_id
            from page_files f join pages g on g.id = f.page_id where f.deleted_at is not null
            union all
            select 'page_comment', c.id, c.uuid, c.workspace_id, g.project_id,
                   left(regexp_replace(c.body, '@\[[0-9a-fA-F-]{36}\]', '@…', 'g'), 120), c.deleted_at, c.deleted_by_id
            from page_comments c join pages g on g.id = c.page_id where c.deleted_at is not null
            union all
            select 'wiki_label', l.id, null, l.workspace_id, null,
                   l.name, l.deleted_at, l.deleted_by_id
            from wiki_labels l where l.deleted_at is not null
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('drop view if exists trash_items');
        (require __DIR__.'/2026_11_10_000443_create_trash_items_view.php')->up();

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['recurrence_id', 'project_id']);
            $table->dropUnique(['recurrence_id', 'occurrence_on']);
            $table->dropColumn(['recurrence_id', 'occurrence_on']);
        });

        Schema::dropIfExists('task_recurrences');
    }
};
