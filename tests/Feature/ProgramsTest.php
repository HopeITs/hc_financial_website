<?php

use App\Livewire\ProgramsScreen;
use App\Models\GlProgram;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * The programs, in the settings (finance request of 2026-11-30).
 */

beforeEach(function () {
    createFinanceSchema();
    seedChartWithTestProjects();
    (require database_path('migrations/2026_12_04_090000_add_programs_and_archive_to_agreements.php'))->up();
    $this->head = User::query()->findOrFail(createFinanceUser('Hoa', 'secret pass'));
});

it('adds, changes and switches off a program on the settings screen', function () {
    $page = Livewire::actingAs($this->head)->test(ProgramsScreen::class)
        ->call('add')->set('nameAr', 'التعليم')->set('nameEn', 'Education')->set('description', 'Schools')->call('save')
        ->assertSet('problems', [])
        ->assertSee('Education');

    $program = GlProgram::query()->where('name_en', 'Education')->sole();

    $page->call('edit', $program->id)->set('nameEn', 'Education and training')->call('save')
        ->call('toggle', $program->id)
        ->call('add')->set('nameAr', 'التعليم')->call('save')
        ->assertHasErrors(['nameAr' => 'unique']);

    expect($program->refresh()->name_en)->toBe('Education and training')
        ->and($program->status->value)->toBe('inactive');
});

it('deletes a program no project is filed under, and keeps one a project is', function () {
    $empty = GlProgram::query()->create(['name_ar' => 'فارغ', 'name_en' => 'Empty', 'status' => 'active']);
    $used = GlProgram::query()->create(['name_ar' => 'الصحة', 'name_en' => 'Health', 'status' => 'active']);
    DB::table('gl_projects')->where('code', 'F2F')->update(['program_id' => $used->id]);

    Livewire::actingAs($this->head)->test(ProgramsScreen::class)
        ->assertSee('F2F')
        ->call('delete', $used->id)
        ->assertSee(trans_choice('programs.linked_cannot_delete', 1, ['name' => 'الصحة', 'count' => 1]))
        ->call('delete', $empty->id)
        ->assertSee(__('programs.deleted', ['name' => 'فارغ']));

    expect(GlProgram::query()->whereKey($used->id)->exists())->toBeTrue()
        ->and(GlProgram::query()->whereKey($empty->id)->exists())->toBeFalse();
});
