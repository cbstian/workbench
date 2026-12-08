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
     * A third kind of wiki: the wiki of an organization (client). A page
     * belongs to a project wiki, an organization wiki or, with neither, the
     * workspace wiki. Subpages stay in the parent's wiki.
     */
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->unsignedBigInteger('client_id')->nullable()->after('project_id');

            $table->foreign(['client_id', 'workspace_id'])
                ->references(['id', 'workspace_id'])->on('clients');
        });

        DB::unprepared(<<<'SQL'
            alter table pages
                add constraint pages_single_wiki_owner check (project_id is null or client_id is null);

            drop index pages_tree_index;
            create index pages_tree_index on pages (workspace_id, project_id, client_id, parent_id, position) where deleted_at is null;

            create or replace function pages_enforce_same_wiki_parent()
            returns trigger
            language plpgsql
            as $$
            declare
                parent_workspace_id bigint;
                parent_project_id bigint;
                parent_client_id bigint;
            begin
                if new.parent_id is null then
                    return new;
                end if;

                select workspace_id, project_id, client_id
                into parent_workspace_id, parent_project_id, parent_client_id
                from pages
                where id = new.parent_id;

                if not found
                    or parent_workspace_id is distinct from new.workspace_id
                    or parent_project_id is distinct from new.project_id
                    or parent_client_id is distinct from new.client_id then
                    raise exception 'A subpage must belong to the same wiki as its parent'
                        using errcode = 'check_violation';
                end if;

                if tg_op = 'UPDATE' and exists (
                    with recursive ancestors as (
                        select id, parent_id from pages where id = new.parent_id
                        union all
                        select p.id, p.parent_id from pages p join ancestors a on p.id = a.parent_id
                    )
                    select 1 from ancestors where id = new.id
                ) then
                    raise exception 'A page cannot be moved under one of its own subpages'
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$;

            drop trigger pages_enforce_same_wiki_parent on pages;

            create trigger pages_enforce_same_wiki_parent
            before insert or update of parent_id, workspace_id, project_id, client_id
            on pages
            for each row
            execute function pages_enforce_same_wiki_parent();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop trigger pages_enforce_same_wiki_parent on pages;

            create or replace function pages_enforce_same_wiki_parent()
            returns trigger
            language plpgsql
            as $$
            declare
                parent_workspace_id bigint;
                parent_project_id bigint;
            begin
                if new.parent_id is null then
                    return new;
                end if;

                select workspace_id, project_id
                into parent_workspace_id, parent_project_id
                from pages
                where id = new.parent_id;

                if not found
                    or parent_workspace_id is distinct from new.workspace_id
                    or parent_project_id is distinct from new.project_id then
                    raise exception 'A subpage must belong to the same wiki as its parent'
                        using errcode = 'check_violation';
                end if;

                if tg_op = 'UPDATE' and exists (
                    with recursive ancestors as (
                        select id, parent_id from pages where id = new.parent_id
                        union all
                        select p.id, p.parent_id from pages p join ancestors a on p.id = a.parent_id
                    )
                    select 1 from ancestors where id = new.id
                ) then
                    raise exception 'A page cannot be moved under one of its own subpages'
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$;

            create trigger pages_enforce_same_wiki_parent
            before insert or update of parent_id, workspace_id, project_id
            on pages
            for each row
            execute function pages_enforce_same_wiki_parent();

            drop index pages_tree_index;
            create index pages_tree_index on pages (workspace_id, project_id, parent_id, position) where deleted_at is null;

            alter table pages drop constraint pages_single_wiki_owner;
        SQL);

        Schema::table('pages', function (Blueprint $table) {
            $table->dropForeign(['client_id', 'workspace_id']);
            $table->dropColumn('client_id');
        });
    }
};
