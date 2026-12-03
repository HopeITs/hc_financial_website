<?php

use App\Enums\RoleId;
use App\Livewire\ProjectsScreen;
use App\Models\Contract;
use App\Models\ContractAudit;
use App\Models\ContractProject;
use App\Models\Donor;
use App\Models\GlAccount;
use App\Models\GlBudgetLine;
use App\Models\GlProject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Deleting and stopping projects (finance request of 2026-12-03): a project money never passed through is deleted with
 * what was set up for it; one with entries can only be stopped, which takes it out of the lists and keeps its history.
 */

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_12_09_090000_add_stopped_to_gl_projects.php'))->up();

    GlAccount::query()->create([
        'code' => '5101', 'parent_code' => null, 'level' => 'posting', 'class' => 'expenses', 'name_en' => 'Salaries', 'name_ar' => 'رواتب',
        'normal_side' => 'debit', 'currency' => 'USD', 'is_cash' => false, 'required_tags' => [], 'is_active' => true,
    ]);
    foreach (['SZH' => 'Science Zone Homs', 'SZA' => 'Science Zone Aleppo'] as $code => $name) {
        GlProject::query()->create(['code' => $code, 'name' => $name, 'restriction' => 'With donor restrictions', 'donor_currency' => 'USD', 'donor_rate' => 1, 'is_general_account' => false]);
    }
});

function psManager(): User
{
    return User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', RoleId::FinancialManager->name, RoleId::FinancialManager->value));
}

it('deletes a project money never passed through, with its budget lines and its share of the agreement', function () {
    $donor = Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas', 'name_ar' => 'كاريتاس', 'type' => 'church_agency', 'country' => 'Poland', 'currency' => 'USD', 'is_active' => true]);
    $contract = Contract::query()->create([
        'number' => 'CON-2026-009', 'donor_id' => $donor->id, 'title' => 'Science Zone', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        'currency' => 'USD', 'amount' => '1000', 'fixed_rate' => '1', 'restriction' => 'restricted', 'status' => 'draft', 'created_by' => 1,
    ]);
    ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => 'SZH', 'amount' => '1000']);
    GlBudgetLine::query()->create(['key' => 'SZH|Teachers', 'project_code' => 'SZH', 'name' => 'Teachers', 'account_code' => '5101', 'budget' => 1000, 'currency' => 'USD']);

    Livewire::actingAs(psManager())->test(ProjectsScreen::class)
        ->assertSeeHtml('data-test="project-SZH"')
        ->call('askDelete', 'SZH')
        ->assertSeeHtml('data-test="delete-goes"')
        ->assertDontSeeHtml('data-test="delete-blocked"')
        ->call('delete')
        ->assertSee(__('projects_admin.deleted', ['project' => 'SZH · Science Zone Homs']));

    expect(GlProject::query()->find('SZH'))->toBeNull()
        ->and(GlBudgetLine::query()->where('project_code', 'SZH')->exists())->toBeFalse()
        ->and(ContractProject::query()->where('project_code', 'SZH')->exists())->toBeFalse()
        ->and(ContractAudit::query()->where('contract_id', $contract->id)->where('action', ContractAudit::SHARE_REMOVED)->exists())->toBeTrue();
});

it('keeps a project with entries, and stops it instead: out of the lists, back in use on request', function () {
    DB::table('gl_vouchers')->insert(['id' => 'JV-2026-0001', 'type' => 'JV', 'date' => '2026-03-01', 'status' => 'approved', 'prepared_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('gl_voucher_lines')->insert([
        'voucher_id' => 'JV-2026-0001', 'line_no' => 1, 'account_code' => '5101', 'project_code' => 'SZA', 'currency' => 'USD', 'rate' => 1,
        'debit_orig' => 100, 'credit_orig' => 0, 'debit_usd' => 100, 'credit_usd' => 0, 'debit_donor' => 0, 'credit_donor' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $page = Livewire::actingAs(psManager())->test(ProjectsScreen::class)
        ->call('askDelete', 'SZA')
        ->assertSeeHtml('data-test="delete-blocked"')
        ->assertDontSeeHtml('data-test="confirm-delete"');

    expect(fn () => $page->call('delete'))->not->toThrow(Throwable::class);
    expect(GlProject::query()->find('SZA'))->not->toBeNull();

    $page->call('stop', 'SZA')
        ->assertSee(__('projects_admin.stopped', ['project' => 'SZA · Science Zone Aleppo']))
        ->assertDontSeeHtml('data-test="project-SZA"')
        ->set('state', 'stopped')
        ->assertSeeHtml('data-test="stopped-SZA"');

    expect(GlProject::query()->inUse()->pluck('code')->all())->not->toContain('SZA')
        ->and(GlProject::query()->find('SZA')->isStopped())->toBeTrue();

    $page->call('reactivate', 'SZA');
    expect(GlProject::query()->inUse()->pluck('code')->all())->toContain('SZA');
});

it('lets only those with the projects screen stop or delete', function () {
    $cashier = User::query()->findOrFail(createFinanceUser('Carl', 'secret pass', RoleId::Cashier->name, RoleId::Cashier->value));

    Livewire::actingAs($cashier)->test(ProjectsScreen::class)->assertForbidden();
    expect(GlProject::query()->count())->toBe(2);
});
