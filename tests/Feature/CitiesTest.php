<?php

use App\Enums\RoleId;
use App\Livewire\CitiesScreen;
use App\Models\GlCity;
use App\Models\User;
use App\Services\MasterData\Cities;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * The cities, in the settings (finance request of 2026-11-30).
 */

beforeEach(function () {
    createFinanceSchema();
    seedChartWithTestProjects();
    $this->head = User::query()->findOrFail(createFinanceUser('Hoa', 'secret pass'));
});

it('deletes a city nothing links, and keeps one an account or a project names', function () {
    $empty = GlCity::query()->create(['name' => 'Daraa', 'name_ar' => 'درعا', 'is_active' => true]);
    $used = GlCity::query()->firstOrCreate(['name' => 'Aleppo'], ['is_active' => true]);
    $cities = app(Cities::class);

    expect($cities->links($empty))->toBe([])
        ->and($cities->links($used))->toHaveKey('projects')
        ->and($cities->delete($used))->not->toBe([])
        ->and(GlCity::query()->whereKey($used->id)->exists())->toBeTrue()
        ->and($cities->delete($empty))->toBe([])
        ->and(GlCity::query()->whereKey($empty->id)->exists())->toBeFalse();
});

it('adds and renames a city on the settings screen, the rename following its accounts', function () {
    $aleppo = GlCity::query()->firstOrCreate(['name' => 'Aleppo'], ['is_active' => true]);
    $accounts = DB::table('gl_accounts')->where('city', 'Aleppo')->count();

    Livewire::actingAs($this->head)->test(CitiesScreen::class)
        ->call('add')->set('name', 'Idlib')->set('nameAr', 'إدلب')->call('save')
        ->assertSet('problems', [])
        ->call('edit', $aleppo->id)->set('name', 'Halab')->call('save')
        ->assertSee('Idlib');

    expect(GlCity::query()->where('name', 'Idlib')->exists())->toBeTrue()
        ->and(DB::table('gl_accounts')->where('city', 'Halab')->count())->toBe($accounts)
        ->and(DB::table('gl_accounts')->where('city', 'Aleppo')->count())->toBe(0);

    $this->actingAs($this->head)->get(route('settings.cities'))->assertOk();
    $this->actingAs(User::query()->findOrFail(createFinanceUser('Carl', 'secret pass', RoleId::Cashier->name, RoleId::Cashier->value)))
        ->get(route('settings.cities'))->assertForbidden();
});
