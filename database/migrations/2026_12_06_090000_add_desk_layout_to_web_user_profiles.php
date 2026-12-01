<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The home page as a desk (finance request of 2026-12-01): `web_user_profiles.desk_layout` keeps the panels each person
 * put on their home page, in order, with their size. Empty means their role's layout. Only adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('web_user_profiles') && ! Schema::hasColumn('web_user_profiles', 'desk_layout')) {
            Schema::table('web_user_profiles', fn (Blueprint $table) => $table->json('desk_layout')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('web_user_profiles', 'desk_layout')) {
            Schema::table('web_user_profiles', fn (Blueprint $table) => $table->dropColumn('desk_layout'));
        }
    }
};
