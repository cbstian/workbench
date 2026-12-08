<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The icon of a project or page is an emoji or an SVG icon written
     * `set:name` (App\Support\ItemIcon); some Tabler names need more than 32
     * characters.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('icon', 64)->nullable()->change();
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->string('icon', 64)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('icon', 32)->nullable()->change();
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->string('icon', 32)->nullable()->change();
        });
    }
};
