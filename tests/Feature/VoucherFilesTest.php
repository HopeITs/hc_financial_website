<?php

use App\Enums\RoleId;
use App\Enums\VoucherStatus;
use App\Livewire\Vouchers;
use App\Models\Payroll;
use App\Models\User;
use App\Models\VoucherAttachment;
use App\Models\VoucherAudit;
use App\Models\WebUserRole;
use App\Services\Ledger\PostVoucher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    seedChartWithTestProjects();
    Storage::fake('local');
});

function vfUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

it('keeps an invoice with an approved voucher, opens it, and writes it in the history', function () {
    $ann = vfUser(RoleId::Accountant, 'Ann');
    $voucher = ledgerApprovedVoucher();

    Livewire::actingAs($ann)->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->assertSeeHtml('data-test="attach-files"')
        ->set('newFiles', [UploadedFile::fake()->create('invoice-77.pdf', 120, 'application/pdf')])
        ->call('attachFiles')
        ->assertHasNoErrors()
        ->assertSee('1 file attached.')
        ->assertSee('invoice-77.pdf');

    $file = VoucherAttachment::query()->where('voucher_id', $voucher->id)->sole();

    expect(Storage::disk('local')->exists($file->stored_path))->toBeTrue()
        ->and(VoucherAudit::query()->where('voucher_id', $voucher->id)->where('action', 'attach')->value('new_value'))->toBe('invoice-77.pdf');

    $this->actingAs($ann)->get(route('entries.vouchers.file', ['voucher' => $voucher->id, 'attachment' => $file->id]))
        ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    // A file is only ever opened through its own voucher, and only by those who see the vouchers.
    $this->actingAs($ann)->get(route('entries.vouchers.file', ['voucher' => 'CPV-2026-9999', 'attachment' => $file->id]))->assertNotFound();
    $this->actingAs(vfUser(RoleId::Employee, 'Emp'))->get(route('entries.vouchers.file', ['voucher' => $voucher->id, 'attachment' => $file->id]))->assertForbidden();
});

it('marks the vouchers that keep files in the list, and shows those with files or those missing them', function () {
    $ann = vfUser(RoleId::Accountant, 'Ann');
    $with = ledgerApprovedVoucher();
    $without = app(PostVoucher::class)->post(ledgerReceipt());
    VoucherAttachment::query()->create(['voucher_id' => $with->id, 'original_name' => 'a.pdf', 'stored_path' => 'voucher-attachments/a.pdf', 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => 1]);
    VoucherAttachment::query()->create(['voucher_id' => $with->id, 'original_name' => 'b.pdf', 'stored_path' => 'voucher-attachments/b.pdf', 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => 1]);

    $page = Livewire::actingAs($ann)->test(Vouchers::class)
        ->assertSeeHtml('data-test="files-'.$with->id.'"')
        ->assertDontSeeHtml('data-test="files-'.$without->id.'"');

    $page->set('files', 'without')->assertSee($without->id)->assertDontSee($with->id);
    $page->set('files', 'with')->assertSee($with->id)->assertDontSee($without->id);
});

it('refuses a file of another kind, and takes a file off only while the voucher waits for approval', function () {
    $ann = vfUser(RoleId::Accountant, 'Ann');
    $pending = app(PostVoucher::class)->post(ledgerReceipt());

    $page = Livewire::actingAs($ann)->withQueryParams(['voucher' => $pending->id])->test(Vouchers::class)
        ->set('newFiles', [UploadedFile::fake()->create('script.exe', 10)])
        ->call('attachFiles')
        ->assertHasErrors('newFiles.0')
        ->assertSet('newFiles', [])
        ->assertSee(__('ledger.builder.files_type'))
        ->set('newFiles', [UploadedFile::fake()->create('receipt.jpg', 50, 'image/jpeg')])
        ->call('attachFiles')
        ->assertHasNoErrors();

    $file = VoucherAttachment::query()->where('voucher_id', $pending->id)->sole();
    $page->call('removeAttachment', $file->id)->assertSee('receipt.jpg is taken off the voucher.');

    expect(VoucherAttachment::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($file->stored_path))->toBeFalse()
        ->and(VoucherAudit::query()->where('voucher_id', $pending->id)->where('action', 'detach')->exists())->toBeTrue();

    $pending->update(['status' => VoucherStatus::Approved]);
    $kept = VoucherAttachment::query()->create(['voucher_id' => $pending->id, 'original_name' => 'kept.pdf', 'stored_path' => 'voucher-attachments/kept.pdf', 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => 1]);

    Livewire::actingAs($ann)->withQueryParams(['voucher' => $pending->id])->test(Vouchers::class)
        ->assertDontSeeHtml('data-test="remove-attachment-'.$kept->id.'"')
        ->call('removeAttachment', $kept->id)
        ->assertForbidden();
});

it('lists the payslips and the summary of the payroll a voucher pays, without attaching them by hand', function () {
    $voucher = ledgerApprovedVoucher();
    $payroll = Payroll::query()->create(['project_code' => 'F2F', 'month' => '2026-03-01', 'status' => 'paid', 'voucher_id' => $voucher->id, 'prepared_by' => 1]);

    Livewire::actingAs(vfUser(RoleId::FinancialManager, 'Fadi'))->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->assertSeeHtml('data-test="voucher-sources"')
        ->assertSee('Payslips · payroll F2F 03/2026')
        ->assertSeeHtml(route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'payslips']));

    // The General Manager sees the vouchers but not the payroll, so is not shown its papers.
    $id = createFinanceUser('Gabriel', 'secret pass', RoleId::Employee->name, RoleId::Employee->value);
    WebUserRole::query()->create(['user_id' => $id, 'role_id' => RoleId::GeneralManager->value]);

    Livewire::actingAs(User::query()->findOrFail($id))->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->assertDontSeeHtml('data-test="voucher-sources"');
});
