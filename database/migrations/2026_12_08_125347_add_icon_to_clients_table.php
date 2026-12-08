<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * An organization (client) is shown with its logo or, without one, with
     * an icon from the library: an emoji or an SVG icon written `set:name`
     * (App\Support\ItemIcon), like projects and pages.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('icon', 64)->nullable()->after('logo_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('icon');
        });
    }
};
