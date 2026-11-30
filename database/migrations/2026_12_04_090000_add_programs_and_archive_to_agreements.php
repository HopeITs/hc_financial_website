<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agreements (finance request of 2026-11-30):
 *
 * - `gl_projects.program_id`: the program (`gl_programs`) a project belongs to, chosen on its agreement;
 * - `gl_contracts.is_archive`: an old agreement entered only to keep and review it with its projects and papers: it is
 *   not approved, has no instalments and makes no voucher.
 *
 * Only adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gl_projects') && ! Schema::hasColumn('gl_projects', 'program_id')) {
            Schema::table('gl_projects', fn (Blueprint $table) => $table->unsignedBigInteger('program_id')->nullable()->index());
        }

        if (Schema::hasTable('gl_contracts') && ! Schema::hasColumn('gl_contracts', 'is_archive')) {
            Schema::table('gl_contracts', fn (Blueprint $table) => $table->boolean('is_archive')->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('gl_contracts', 'is_archive')) {
            Schema::table('gl_contracts', fn (Blueprint $table) => $table->dropColumn('is_archive'));
        }

        if (Schema::hasColumn('gl_projects', 'program_id')) {
            Schema::table('gl_projects', function (Blueprint $table) {
                $table->dropIndex(['program_id']);
                $table->dropColumn('program_id');
            });
        }
    }
};
