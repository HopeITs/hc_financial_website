<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project can be stopped (finance request of 2026-12-03): it leaves every list a person chooses a project from (the
 * payroll, the users' projects, the vouchers, requests and the rest), while its past entries stay in the reports.
 * `stopped_at` and `stopped_by` say when and by whom; null is a project in use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_projects', function (Blueprint $table) {
            $table->timestamp('stopped_at')->nullable();
            $table->unsignedBigInteger('stopped_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gl_projects', function (Blueprint $table) {
            $table->dropColumn(['stopped_at', 'stopped_by']);
        });
    }
};
