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
     * Workspace-wiki pages are shared client by client (decidida 2026-11-29):
     * a client sees none until a page is assigned to it. Pages that were
     * marked visible to every client go back to hidden.
     */
    public function up(): void
    {
        Schema::create('client_page', function (Blueprint $table) {
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('page_id');

            $table->primary(['page_id', 'client_id']);
            $table->index(['client_id', 'page_id']);

            $table->foreign(['page_id', 'workspace_id'])
                ->references(['id', 'workspace_id'])->on('pages')
                ->cascadeOnDelete();
            $table->foreign(['client_id', 'workspace_id'])
                ->references(['id', 'workspace_id'])->on('clients')
                ->cascadeOnDelete();
        });

        DB::table('pages')->whereNull('project_id')->update(['is_visible_to_client' => false]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_page');
    }
};
