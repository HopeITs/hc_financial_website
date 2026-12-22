<?php

use App\Enums\FundSource;
use App\Enums\RoleId;
use App\Enums\VoucherType;
use App\Livewire\FileCenterScreen;
use App\Models\MicroQuote;
use App\Models\Purchase;
use App\Models\PurchaseQuote;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherAttachment;
use App\Services\Files\FileCenter;
use App\Services\Files\FilePaper;
use App\Services\Ledger\LineDraft;
use App\Services\Loans\MicroFiles;
use App\Services\Purchasing\PurchaseFiles;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_create_request_module_tables.php'))->up();
    (require database_path('migrations/2026_11_24_100000_create_purchase_files.php'))->up();
    (require database_path('migrations/2026_12_11_090000_make_purchase_files_their_own_request.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    seedChartWithTestProjects();
    Storage::fake('local');
});

function fcUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

/** A purchase of F2F with two quotes, the first with its scan on the disk, the second without. */
function fcPurchase(User $by): Purchase
{
    $purchase = app(PurchaseFiles::class)->create($by, ['project' => 'F2F', 'kind' => Purchase::GOODS, 'title' => 'Paint', 'currency' => 'USD', 'location' => 'Aleppo'], [
        ['budget_line' => 'F2F|Maintenance', 'description' => 'Paint', 'unit' => 'can', 'quantity' => '1', 'estimated_price' => '50'],
    ]);
    Storage::disk('local')->put('purchase-quotes/one.pdf', 'quote one');
    PurchaseQuote::query()->create(['purchase_id' => $purchase->id, 'supplier' => 'Al Amal', 'original_name' => '../Amal: offer.pdf', 'stored_path' => 'purchase-quotes/one.pdf', 'created_by' => 1]);
    PurchaseQuote::query()->create(['purchase_id' => $purchase->id, 'supplier' => 'Al Nour', 'created_by' => 1]);

    return $purchase;
}

/** An approved voucher on the project, with one file of its own. */
function fcVoucher(string $project, string $file): Voucher
{
    $voucher = ledgerApprovedVoucher([], [
        new LineDraft('1111', 'USD', debit: 100, projectCode: $project, fundSource: FundSource::DonorGrant),
        new LineDraft('4001', 'USD', credit: 100, projectCode: $project),
    ]);
    Storage::disk('local')->put('voucher-attachments/'.$file, 'content of '.$file);
    VoucherAttachment::query()->create(['voucher_id' => $voucher->id, 'original_name' => $file, 'stored_path' => 'voucher-attachments/'.$file, 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => 1]);

    return $voucher;
}

/** @return list<string> the names in a downloaded ZIP */
function fcNames(string $path): array
{
    $zip = new ZipArchive;
    $zip->open($path);
    $names = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    $zip->close();

    return $names;
}

it('shows an operation\'s papers in the order of the work, and marks the missing one', function () {
    $ann = fcUser(RoleId::Accountant, 'Ann');
    $purchase = fcPurchase($ann);
    $center = app(FileCenter::class);

    $folder = $center->folders($ann, 'purchases', $center->query($ann, 'purchases')->get())[0];
    expect(array_map(fn (FilePaper $paper): array => [$paper->step, $paper->state], $folder->papers))
        ->toBe([[1, 'form'], [2, 'file'], [2, 'missing'], [3, 'form']])
        ->and($folder->missing())->toBe(1);

    Livewire::actingAs($ann)->withQueryParams(['kind' => 'purchases'])->test(FileCenterScreen::class)
        ->assertSeeHtml('data-test="folder-'.$purchase->id.'"')
        ->assertSeeHtml('data-test="missing-'.$purchase->id.'"')
        ->assertDontSeeHtml('data-test="download-everything"')
        ->set('project', 'F2F')
        ->assertSeeHtml('data-test="download-everything"')
        ->set('search', 'nothing like it')
        ->assertSeeHtml('data-test="files-empty"');
});

it('downloads an operation, one file of it, or a whole project, in numbered folders with an index', function () {
    $ann = fcUser(RoleId::Accountant, 'Ann');
    $purchase = fcPurchase($ann);
    $voucher = fcVoucher('F2F', 'receipt.pdf');
    $file = VoucherAttachment::query()->sole();

    // The name a person uploaded never leads out of its folder.
    $names = fcNames($this->actingAs($ann)->get(route('operations.files.download', ['kind' => 'purchases', 'pick' => [(string) $purchase->id]]))
        ->assertOk()->baseResponse->getFile()->getPathname());
    expect($names)->toHaveCount(2)
        ->and($names[0])->toStartWith('Purchases/')->toEndWith('/02 - Amal offer.pdf')->not->toContain('..')
        ->and($names[1])->toBe('File index.xlsx');

    $names = fcNames($this->actingAs($ann)->get(route('operations.files.download', ['kind' => 'vouchers', 'pick' => [$voucher->id.':a'.$file->id]]))
        ->assertOk()->baseResponse->getFile()->getPathname());
    expect($names[0])->toEndWith($voucher->id.'/01 - receipt.pdf');

    $names = fcNames($this->actingAs($ann)->get(route('operations.files.download', ['kind' => 'all', 'project' => 'F2F']))
        ->assertOk()->baseResponse->getFile()->getPathname());
    expect($names)->toHaveCount(3);

    // Everything at once needs a month or a project.
    $this->actingAs($ann)->get(route('operations.files.download', ['kind' => 'all']))
        ->assertRedirect()->assertSessionHas('file_center_problem', __('file_center.problem.choose'));
    $this->actingAs($ann)->get(route('operations.files.download', ['kind' => 'payrolls', 'year' => '2026']))
        ->assertRedirect()->assertSessionHas('file_center_problem', __('file_center.problem.empty'));
});

it('gives each person only the papers of their screens and projects', function () {
    $ann = fcUser(RoleId::Accountant, 'Ann');
    $purchase = fcPurchase($ann);
    fcVoucher('F2F', 'f2f.pdf');
    $other = fcVoucher('SZ', 'sz.pdf');
    $center = app(FileCenter::class);

    // A project manager sees neither the vouchers nor the payroll, and only their projects' purchases.
    $pam = fcUser(RoleId::ProjectManager, 'Pam');
    giveProjects((int) $pam->getKey(), ['SZ']);
    expect($center->kindsFor($pam))->not->toContain('vouchers')->not->toContain('payrolls')
        ->and($center->query($pam, 'purchases')->count())->toBe(0);
    $this->actingAs($pam)->get(route('operations.files.download', ['kind' => 'vouchers', 'pick' => [$other->id]]))->assertForbidden();
    $this->actingAs($pam)->get(route('operations.files.download', ['kind' => 'purchases', 'pick' => [(string) $purchase->id]]))
        ->assertRedirect()->assertSessionHas('file_center_problem', __('file_center.problem.empty'));

    // An accountant limited to a project sees its vouchers only.
    $sam = fcUser(RoleId::Accountant, 'Sam');
    giveProjects((int) $sam->getKey(), ['SZ']);
    app(App\Services\Projects\ProjectAccess::class)->switchTo((int) $sam->getKey(), true);
    expect($center->query($sam, 'vouchers')->pluck('id')->all())->toBe([$other->id]);

    $this->actingAs(fcUser(RoleId::Employee, 'Emp'))->get(route('operations.files'))->assertForbidden();
});

it('keeps a beneficiary\'s scans from the managers of other projects', function () {
    $ann = fcUser(RoleId::Accountant, 'Ann');
    $file = app(MicroFiles::class)->save($ann, null, [
        'beneficiary' => 'Huda Saleh', 'mobile' => '0944 123 456', 'national_number' => '0102', 'project_number' => '3520', 'profession' => 'Upholstery', 'address' => 'Aleppo',
        'funding' => 'project:F2F', 'currency' => 'USD', 'requested_amount' => '1000', 'recovery_percent' => '50', 'instalment_amount' => '50',
    ], [['name' => 'Sewing machine', 'kind' => 'Juki', 'quantity' => '1', 'condition' => 'new']]);
    Storage::disk('local')->put('micro-quotes/q.pdf', 'quote');
    $quote = MicroQuote::query()->create(['loan_id' => $file->id, 'supplier' => 'Huda', 'source' => MicroQuote::BENEFICIARY, 'quoted_on' => '2026-05-01', 'amount' => '1000', 'currency' => 'USD', 'original_name' => 'q.pdf', 'stored_path' => 'micro-quotes/q.pdf', 'created_by' => 1]);
    $address = route('micro.files.document', ['kind' => 'quote', 'id' => $quote->id]);

    $pam = fcUser(RoleId::ProjectManager, 'Pam');
    giveProjects((int) $pam->getKey(), ['SZ']);
    $this->actingAs($pam)->get($address)->assertNotFound();
    $this->actingAs($ann)->get($address)->assertOk();
});

it('files a payment without its invoice as missing one', function () {
    $ann = fcUser(RoleId::Accountant, 'Ann');
    $voucher = ledgerApprovedVoucher();
    $voucher->forceFill(['type' => VoucherType::Payment])->save();
    $center = app(FileCenter::class);

    expect($center->folders($ann, 'vouchers', $center->query($ann, 'vouchers')->get())[0]->missing())->toBe(1);
});
