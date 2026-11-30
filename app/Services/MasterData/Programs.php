<?php

namespace App\Services\MasterData;

use App\Models\GlProgram;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The list of programs (finance request of 2026-11-30, in the settings, like the cities): adding, changing, switching
 * off, and deleting a program that no project is linked to.
 */
class Programs
{
    /**
     * The projects filed under each program, by program id.
     *
     * @return array<int, list<string>> program id => project codes
     */
    public function projects(): array
    {
        if (! Schema::hasColumn('gl_projects', 'program_id')) {
            return [];
        }

        $linked = [];
        foreach (DB::table('gl_projects')->whereNotNull('program_id')->orderBy('code')->get(['code', 'program_id']) as $row) {
            $linked[(int) $row->program_id][] = (string) $row->code;
        }

        return $linked;
    }

    /** How many projects a program holds, here and in the older project filing. */
    public function linkCount(GlProgram $program): int
    {
        $count = Schema::hasColumn('gl_projects', 'program_id') ? DB::table('gl_projects')->where('program_id', $program->id)->count() : 0;

        if (Schema::hasTable('gl_program_projects')) {
            $count += DB::table('gl_program_projects')->where('program_source', 'web')->where('program_id', $program->id)->count();
        }

        return $count;
    }

    /** Deletes a program no project is linked to; returns how many projects still link it otherwise (and deletes nothing). */
    public function delete(GlProgram $program): int
    {
        $count = $this->linkCount($program);

        if ($count === 0) {
            $program->delete();
        }

        return $count;
    }
}
