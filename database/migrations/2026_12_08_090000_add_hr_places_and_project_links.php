<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each employee from HC HR on the project whose payroll they are on (finance request of 2026-12-02).
 * - `gl_staff.hr_program_id`, `hr_city_id`, `hr_center_id`: where their HR position is (HR ids);
 * - `gl_staff.project_source`: how the project was chosen: `link` (a link below), `tracking` (the one project that
 *   HC Tracking's agreements give that program and city), `manual` (chosen by hand), or null (entered before);
 * - `gl_staff.project_options`: the projects found for their place when there is more than one;
 * - `gl_staff.project_review`: HR moved them to another place while their project was chosen by hand;
 * - `gl_hr_project_links`: a program and city of HR (and a center, or any center) linked by hand to a project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_staff', function (Blueprint $table) {
            $table->unsignedBigInteger('hr_program_id')->nullable()->after('hr_contract_id');
            $table->unsignedBigInteger('hr_city_id')->nullable()->after('hr_program_id');
            $table->unsignedBigInteger('hr_center_id')->nullable()->after('hr_city_id');
            $table->string('project_source', 8)->nullable()->after('project_code');
            $table->json('project_options')->nullable()->after('project_source');
            $table->boolean('project_review')->default(false)->after('project_options');
        });

        Schema::create('gl_hr_project_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hr_program_id');
            $table->unsignedBigInteger('hr_city_id');
            $table->unsignedBigInteger('hr_center_id')->nullable();
            $table->string('project_code', 16);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['hr_program_id', 'hr_city_id', 'hr_center_id'], 'gl_hr_project_links_place_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gl_hr_project_links');

        Schema::table('gl_staff', function (Blueprint $table) {
            $table->dropColumn(['hr_program_id', 'hr_city_id', 'hr_center_id', 'project_source', 'project_options', 'project_review']);
        });
    }
};
