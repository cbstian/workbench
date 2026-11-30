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
     * A project belongs to a workspace and optionally to a client of the same
     * workspace (RN-02, RN-13, A-04). Its team holds admins and members, and
     * the account owner when they take a task, never client users (RN-21);
     * task assignees reference this table, which is how RN-18 reaches the
     * database. The owner has no workspace_user row, so the team references
     * users and a trigger checks the role; leaving the workspace removes the
     * user from its teams.
     *
     * Priority, due date and pause feed the workspace board (E11). The row
     * order (board_position) is shared by the workspace; hiding a row is per
     * user (board_project_hides).
     */
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->default(DB::raw('uuidv7()'));
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('icon', 32)->nullable();
            $table->boolean('is_visible_to_client')->default(false);
            $table->string('priority', 16)->default('none');
            $table->date('due_on')->nullable();
            $table->timestampTz('paused_at')->nullable();
            $table->foreignId('paused_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->bigInteger('board_position')->default(0);
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->unique(['id', 'workspace_id']);
            $table->index('client_id');

            $table->foreign(['client_id', 'workspace_id'])
                ->references(['id', 'workspace_id'])->on('clients');
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('user_id');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['project_id', 'user_id']);
            $table->index(['user_id', 'project_id']);
            $table->index(['workspace_id', 'user_id']);

            $table->foreign(['project_id', 'workspace_id'])
                ->references(['id', 'workspace_id'])->on('projects')
                ->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('board_project_hides', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['user_id', 'project_id']);
        });

        DB::statement("alter table projects add constraint projects_priority_check check (priority in ('none', 'low', 'medium', 'high', 'urgent'))");
        DB::statement('create index projects_workspace_board_position_index on projects (workspace_id, board_position) where deleted_at is null');
        DB::statement('create index projects_workspace_id_name_active_index on projects (workspace_id, name) where deleted_at is null');
        DB::statement('create index projects_name_trgm_index on projects using gin (name gin_trgm_ops) where deleted_at is null');
        DB::statement('create index projects_trash_index on projects (workspace_id, deleted_at) where deleted_at is not null');

        DB::unprepared(<<<'SQL'
            create or replace function project_user_requires_internal_role()
            returns trigger
            language plpgsql
            as $$
            begin
                if not exists (
                    select 1 from workspace_user
                    where workspace_id = new.workspace_id
                        and user_id = new.user_id
                        and role in ('admin', 'member')
                ) and not exists (
                    select 1 from workspaces
                    join accounts on accounts.id = workspaces.account_id
                    where workspaces.id = new.workspace_id
                        and accounts.owner_id = new.user_id
                ) then
                    raise exception 'Only the account owner, admins and members can join a project team (RN-18, RN-21)'
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$;

            create trigger project_user_requires_internal_role
            before insert or update on project_user
            for each row
            execute function project_user_requires_internal_role();

            create or replace function workspace_user_leaves_project_teams()
            returns trigger
            language plpgsql
            as $$
            begin
                delete from project_user
                where workspace_id = old.workspace_id and user_id = old.user_id;

                return old;
            end;
            $$;

            create trigger workspace_user_leaves_project_teams
            after delete on workspace_user
            for each row
            execute function workspace_user_leaves_project_teams();
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('drop trigger if exists workspace_user_leaves_project_teams on workspace_user');
        DB::statement('drop function if exists workspace_user_leaves_project_teams()');

        Schema::dropIfExists('board_project_hides');
        Schema::dropIfExists('project_user');
        Schema::dropIfExists('projects');

        DB::statement('drop function if exists project_user_requires_internal_role()');
    }
};
