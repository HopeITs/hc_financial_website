<?php

use App\Enums\FundSource;
use App\Enums\RoleId;
use App\Enums\VoucherStatus;
use App\Livewire\ApprovalsInboxScreen;
use App\Livewire\MySignature;
use App\Livewire\Vouchers;
use App\Models\DocumentSignature;
use App\Models\User;
use App\Models\UserSignature;
use App\Models\Voucher;
use App\Services\Ledger\LineDraft;
use App\Services\Ledger\PostVoucher;
use App\Services\Signatures\Signatures;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/** A 1x1 PNG, as the signature pad sends it. */
const SIGNATURE_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_12_18_090000_create_signature_tables.php'))->up();
    (require database_path('migrations/2026_12_22_090000_bind_signatures_to_their_papers.php'))->up();
    seedChartWithTestProjects();
});

function esUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

function esVoucher(User $by): Voucher
{
    return app(PostVoucher::class)->post(ledgerReceipt(['preparedBy' => (int) $by->getAuthIdentifier()], [
        new LineDraft('1111', 'USD', debit: 100, projectCode: 'F2F', fundSource: FundSource::DonorGrant),
        new LineDraft('4001', 'USD', credit: 100, projectCode: 'F2F'),
    ]));
}

function esSignature(User $user, string $pin = '2468'): void
{
    app(Signatures::class)->setUp($user, SIGNATURE_PNG, $pin, $pin);
}

it('sets up a signature kept encrypted behind a PIN, and asks for the current PIN to replace it', function () {
    $ann = esUser(RoleId::Accountant, 'Ann');

    Livewire::actingAs($ann)->test(MySignature::class)
        ->set('image', 'data:image/png;base64,bm90IGEgcG5n')
        ->set('pin', '12')
        ->set('confirm', '12')
        ->call('save')
        ->assertSee(__('signatures.problem.image'))
        ->assertSee(__('signatures.problem.pin'))
        ->set('image', SIGNATURE_PNG)
        ->set('pin', '1357')
        ->set('confirm', '1357')
        ->call('save')
        ->assertSee(__('signatures.saved'))
        ->assertSeeHtml('data-test="current-signature"');

    $row = UserSignature::query()->findOrFail($ann->getAuthIdentifier());
    expect($row->getRawOriginal('image'))->not->toContain('iVBORw0KGgo')
        ->and($row->image)->toBe(SIGNATURE_PNG)
        ->and($row->pin_hash)->not->toBe('1357');

    Livewire::actingAs($ann)->test(MySignature::class)
        ->set('image', SIGNATURE_PNG)->set('pin', '9999')->set('confirm', '9999')->set('currentPin', '0000')
        ->call('save')
        ->assertSee(__('signatures.problem.current_pin'));

    expect(Hash::check('1357', $row->fresh()->pin_hash))->toBeTrue();
});

it('approves and signs a voucher only with the right PIN, then prints the signature with a code anyone can check', function () {
    $ann = esUser(RoleId::Accountant, 'Ann');
    $fatima = esUser(RoleId::FinancialManager, 'Fatima');
    esSignature($fatima);
    $voucher = esVoucher($ann);

    $page = Livewire::actingAs($fatima)->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->assertSeeHtml('data-test="approve-sign-pin"')
        ->set('signPin', '1111')
        ->call('approve')
        ->assertSee(__('signatures.problem.wrong_pin'));

    expect($voucher->fresh()->status)->toBe(VoucherStatus::PendingApproval);

    $page->set('signPin', '2468')->call('approve')
        ->assertSee(__('vouchers.approved_notice', ['number' => $voucher->id]))
        ->assertSeeHtml('data-test="signed-approved"');

    $signature = DocumentSignature::query()->where(['document_type' => 'voucher', 'document_id' => $voucher->id])->sole();
    expect($voucher->fresh()->status)->toBe(VoucherStatus::Approved)
        ->and($signature->role)->toBe('approved')
        ->and($signature->user_id)->toBe((int) $fatima->getAuthIdentifier());

    $this->actingAs($ann)->get(route('entries.vouchers.print', $voucher->id))
        ->assertOk()
        ->assertSee('data-test="print-signed-approved"', false)
        ->assertSee($signature->code)
        ->assertSee(SIGNATURE_PNG, false);

    $this->actingAs($ann)->get(route('signatures.check', $signature->code))
        ->assertOk()->assertSee(__('signatures.check_valid'))->assertSee('Fatima');

    // A row changed after signing no longer matches its digest.
    $signature->forceFill(['user_id' => (int) $ann->getAuthIdentifier()])->save();
    $this->actingAs($ann)->get(route('signatures.check', $signature->code))->assertSee(__('signatures.check_tampered'));

    $this->actingAs($ann)->get(route('signatures.check', 'ZZZZZZZZZZ'))->assertSee(__('signatures.check_unknown'));
});

it('still approves without a PIN for a person who has no signature, and the preparer signs their own box', function () {
    $ann = esUser(RoleId::Accountant, 'Ann');
    $fatima = esUser(RoleId::FinancialManager, 'Fatima');
    esSignature($ann, '8642');
    $voucher = esVoucher($ann);

    Livewire::actingAs($ann)->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->assertSeeHtml('data-test="sign-paper"')
        ->set('signPin', '8642')
        ->call('signPaper')
        ->assertSet('failures', [])
        ->assertSet('notice', __('signatures.signed_notice'))
        ->assertSeeHtml('data-test="signed-prepared"')
        ->assertDontSeeHtml('data-test="sign-paper"');

    Livewire::actingAs($fatima)->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->assertSeeHtml('data-test="no-signature-hint"')
        ->assertDontSeeHtml('data-test="approve-sign-pin"')
        ->call('signPaper')
        ->assertSet('failures', [__('signatures.problem.none')]);

    Livewire::actingAs($fatima)->withQueryParams(['voucher' => $voucher->id])->test(Vouchers::class)
        ->call('approve');

    expect($voucher->fresh()->status)->toBe(VoucherStatus::Approved)
        ->and(DocumentSignature::query()->pluck('role')->all())->toBe(['prepared']);
});

it('takes the signature off a paper that changed after it was signed, and lets it be signed again', function () {
    $ann = esUser(RoleId::Accountant, 'Ann');
    esSignature($ann);
    $voucher = esVoucher($ann);
    $signatures = app(Signatures::class);
    $first = $signatures->sign($ann, 'voucher', $voucher->id, '2468')[0];

    expect($signatures->verify($first->code)['state'])->toBe('valid');

    $voucher->update(['description' => 'Something else']);

    expect($signatures->forDocument('voucher', $voucher->id))->toBe([])
        ->and($signatures->verify($first->code)['state'])->toBe('changed');
    $this->actingAs($ann)->get(route('signatures.check', $first->code))->assertOk()->assertSeeHtml('data-test="check-changed"');

    $second = $signatures->sign($ann, 'voucher', $voucher->id, '2468')[0];

    expect($signatures->forDocument('voucher', $voucher->id)['prepared']['code'])->toBe($second->code)
        ->and($signatures->verify($first->code)['state'])->toBe('changed');
});

it('leaves the papers already signed as they were when a person changes their signature', function () {
    $ann = esUser(RoleId::Accountant, 'Ann');
    esSignature($ann);
    $voucher = esVoucher($ann);
    $signatures = app(Signatures::class);
    $signatures->sign($ann, 'voucher', $voucher->id, '2468');

    $other = 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nanother");
    $signatures->setUp($ann, $other, '1357', '1357', '2468');

    expect($signatures->forDocument('voucher', $voucher->id)['prepared']['image'])->toBe(SIGNATURE_PNG);
});

it('asks for the PIN on the approvals page too, and signs what is approved there', function () {
    $ann = esUser(RoleId::Accountant, 'Ann');
    $fatima = esUser(RoleId::FinancialManager, 'Fatima');
    esSignature($fatima);
    $first = esVoucher($ann);
    $second = esVoucher($ann);

    $page = Livewire::actingAs($fatima)->test(ApprovalsInboxScreen::class)
        ->assertSeeHtml('data-test="inbox-pin"')
        ->call('approve', 'vouchers', $first->id)
        ->assertSet('problems', [__('signatures.problem.wrong_pin')])
        ->call('approveEverything')
        ->assertSet('problems', [__('signatures.problem.wrong_pin')]);

    expect(Voucher::query()->where('status', VoucherStatus::Approved->value)->count())->toBe(0);

    $page->set('signPin', '2468')->call('approveEverything')->assertSet('problems', [])->assertSet('signPin', '');

    expect($first->fresh()->status)->toBe(VoucherStatus::Approved)
        ->and(DocumentSignature::query()->where('role', 'approved')->pluck('document_id')->all())->toEqualCanonicalizing([$first->id, $second->id]);
});

it('locks signing for a while after five wrong PINs, even with the right one', function () {
    $fatima = esUser(RoleId::FinancialManager, 'Fatima');
    esSignature($fatima);
    $page = Livewire::actingAs($fatima)->withQueryParams(['voucher' => esVoucher(esUser(RoleId::Accountant, 'Ann'))->id])->test(Vouchers::class);

    foreach (range(1, 5) as $try) {
        $page->set('signPin', '0000')->call('approve');
    }

    $page->set('signPin', '2468')->call('approve')->assertSee(__('signatures.problem.locked', ['minutes' => 10]));

    expect(DocumentSignature::query()->count())->toBe(0)
        ->and(Voucher::query()->where('status', VoucherStatus::Approved->value)->count())->toBe(0);
});
