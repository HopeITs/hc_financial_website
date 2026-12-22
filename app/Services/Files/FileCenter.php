<?php

namespace App\Services\Files;

use App\Enums\VoucherType;
use App\Models\BudgetVersion;
use App\Models\Contract;
use App\Models\ContractReceipt;
use App\Models\ContractReport;
use App\Models\LedgerRequest;
use App\Models\MicroLoan;
use App\Models\MicroPurchase;
use App\Models\Payroll;
use App\Models\Purchase;
use App\Models\PurchaseQuote;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherAttachment;
use App\Services\Projects\ProjectAccess;
use App\Support\Navigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Every file of the finances in one place (finance request of 2026-12-22), by operation: each purchase, payroll,
 * beneficiary, request, agreement and voucher is a folder, with its papers in the order of the work, those kept as
 * files, those the program prints, and those that should be there and are not. Nothing is stored again: the papers are
 * read from the operations.
 *
 * A person finds here only what they may open on the operations' own screens, and a person limited to some projects only
 * those projects' papers. A voucher's files show to those who see the vouchers.
 *
 * @phpstan-type Filters array{year?: string, month?: string, project?: string, search?: string}
 */
class FileCenter
{
    public const PURCHASES = 'purchases';

    public const PAYROLLS = 'payrolls';

    public const MICRO = 'micro';

    public const REQUESTS = 'requests';

    public const AGREEMENTS = 'agreements';

    public const VOUCHERS = 'vouchers';

    /** kind => [the screen that opens it, its table, the date it is filed by] */
    private const KINDS = [
        self::PURCHASES => ['purchases', 'gl_purchases', 'created_at'],
        self::PAYROLLS => ['payroll', 'gl_payrolls', 'month'],
        self::MICRO => ['microfiles', 'gl_micro_quotes', 'created_at'],
        self::REQUESTS => ['requests', 'gl_requests', 'created_at'],
        self::AGREEMENTS => ['contracts', 'gl_contracts', 'starts_on'],
        self::VOUCHERS => ['vouchers', 'gl_vouchers', 'date'],
    ];

    public function __construct(private readonly ProjectAccess $access) {}

    /** @return list<string> the kinds of operation the person may open */
    public function kindsFor(User $user): array
    {
        return array_values(array_filter(
            array_keys(self::KINDS),
            fn (string $kind): bool => $user->canOnScreen(self::KINDS[$kind][0]) && Schema::hasTable(self::KINDS[$kind][1]),
        ));
    }

    /**
     * The operations of a kind the person may open, newest first.
     *
     * @param  Filters  $filters
     * @return Builder<covariant Model>
     */
    public function query(User $user, string $kind, array $filters = []): Builder
    {
        abort_unless(in_array($kind, $this->kindsFor($user), true), 403);

        $limit = $this->access->limitedTo($user);
        $project = trim($filters['project'] ?? '');
        $search = trim($filters['search'] ?? '');
        $like = '%'.$search.'%';
        $number = (int) preg_replace('/\D/', '', $search);
        $date = self::KINDS[$kind][2];

        $query = match ($kind) {
            self::PURCHASES => Purchase::query()->where('stage', '!=', Purchase::CANCELLED)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('title', 'like', $like)->orWhere('id', $number))),
            self::PAYROLLS => Payroll::query()
                ->when($search !== '', fn (Builder $query) => $query->where('project_code', 'like', $like)),
            // The files of the program; the loans brought from the old one have no papers here.
            self::MICRO => MicroLoan::query()->whereNotNull('requested_amount')->where('stage', '!=', MicroLoan::CANCELLED)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('beneficiary', 'like', $like)->orWhere('project_number', 'like', $like))),
            // A purchase file makes its own request when its order is approved: its papers are in the purchase's folder.
            self::REQUESTS => LedgerRequest::query()
                ->when(Schema::hasTable('gl_purchases'), fn (Builder $query) => $query->whereNotIn('id', Purchase::query()->whereNotNull('request_id')->select('request_id')))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('description', 'like', $like)->orWhere('id', $number))),
            self::AGREEMENTS => Contract::query()->visibleTo($limit)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('number', 'like', $like)->orWhere('title', 'like', $like))),
            self::VOUCHERS => $this->otherVouchers($user)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('id', 'like', $like)->orWhere('description', 'like', $like))),
        };

        // An agreement and a voucher may cover more than one project; the others belong to one.
        $in = fn (Builder $query, array $codes) => match ($kind) {
            self::AGREEMENTS => $query->whereHas('projects', fn (Builder $share) => $share->whereIn('project_code', $codes)),
            self::VOUCHERS => $query->whereHas('lines', fn (Builder $line) => $line->whereIn('project_code', $codes)),
            default => $query->whereIn('project_code', $codes),
        };

        if ($limit !== null) {
            $kind === self::VOUCHERS ? $this->withinProjects($query, $limit) : $in($query, $limit);
        }
        if ($project !== '') {
            $in($query, [$project]);
        }

        return $query
            ->when(preg_match('/^\d{4}$/', $filters['year'] ?? '') === 1, fn (Builder $query) => $query->whereYear($date, (int) $filters['year']))
            ->when(preg_match('/^(0[1-9]|1[0-2])$/', $filters['month'] ?? '') === 1, fn (Builder $query) => $query->whereMonth($date, (int) $filters['month']))
            ->orderByDesc($date)->orderByDesc('id');
    }

    /**
     * The folders of operations given by `query`.
     *
     * @param  iterable<Model>  $operations
     * @return list<FileFolder>
     */
    public function folders(User $user, string $kind, iterable $operations): array
    {
        $models = new Collection($operations instanceof Collection ? $operations->all() : [...$operations]);

        return match ($kind) {
            self::PURCHASES => $this->purchases($user, $models),
            self::PAYROLLS => $this->payrolls($user, $models),
            self::MICRO => $this->micro($user, $models),
            self::REQUESTS => $this->requests($user, $models),
            self::AGREEMENTS => $this->agreements($user, $models),
            self::VOUCHERS => $this->vouchers($user, $models),
            default => [],
        };
    }

    /**
     * The vouchers whose papers are in no other folder the person has: those of a purchase, a payroll, a beneficiary, a
     * request or an agreement are there with the rest of the operation.
     *
     * @return Builder<Voucher>
     */
    private function otherVouchers(User $user): Builder
    {
        $kinds = $this->kindsFor($user);
        $query = Voucher::query();

        if (in_array(self::PURCHASES, $kinds, true)) {
            $query->whereNotIn('id', Purchase::query()->whereNotNull('voucher_id')->select('voucher_id'));
        }
        if (in_array(self::PAYROLLS, $kinds, true)) {
            $query->whereNotIn('id', Payroll::query()->whereNotNull('voucher_id')->select('voucher_id'));
        }
        if (in_array(self::MICRO, $kinds, true)) {
            $query->whereNotIn('id', MicroPurchase::query()->whereNotNull('voucher_id')->select('voucher_id'))
                ->whereNotIn('id', MicroLoan::query()->whereNotNull('requested_amount')->whereNotNull('closing_voucher_id')->select('closing_voucher_id'));
        }
        if (in_array(self::AGREEMENTS, $kinds, true) && Schema::hasTable('gl_contract_receipts')) {
            $query->whereNotIn('id', ContractReceipt::query()->whereNotNull('voucher_id')->select('voucher_id'));
        }
        if (in_array(self::REQUESTS, $kinds, true) && Schema::hasColumn('gl_vouchers', 'request_id')) {
            $query->whereNull('request_id');
        }

        return $query;
    }

    /**
     * @param  Collection<int, Purchase>  $purchases
     * @return list<FileFolder>
     */
    private function purchases(User $user, Collection $purchases): array
    {
        $purchases->load('quotes');
        $attached = $this->attached($user, $purchases->pluck('voucher_id')->all());

        return $purchases->map(function (Purchase $purchase) use ($user, $attached): FileFolder {
            $form = fn (int $step, string $form): FilePaper => FilePaper::form($step, __('purchases.forms.'.$form).' · '.$purchase->number(strtoupper($form)),
                route(Navigation::routeName('purchases').'.print', ['purchase' => $purchase->id, 'form' => $form]));
            $papers = [$form(1, 'pr')];

            foreach ($purchase->quotes as $quote) {
                $label = __('voucher_files.sources.supplier_quote', ['supplier' => $quote->supplier]);
                $papers[] = (string) $quote->stored_path !== ''
                    ? FilePaper::file(2, $label, route(Navigation::routeName('purchases').'.quote', ['quote' => $quote->id]), 'q'.$quote->id, (string) $quote->original_name, (string) $quote->stored_path)
                    : FilePaper::missing(2, $label);
            }

            if ($purchase->quotes->isNotEmpty()) {
                $papers[] = $form(3, 'cba');
            }
            if ($purchase->awarded_quote_id !== null && $purchase->stage !== Purchase::SOURCING) {
                $papers[] = $form(4, 'po');
            }
            if ($purchase->received_on !== null) {
                $papers[] = $form(5, $purchase->kind === Purchase::SERVICE ? 'srn' : 'grn');
                $papers[] = $form(6, 'rdp');
            }

            return $this->folder(self::PURCHASES, $purchase, $purchase->number('PR').' '.$purchase->title, __('purchases.stages.'.$purchase->stage), (string) $purchase->project_code,
                Navigation::routeName('purchases'), 'file', [...$papers, ...$this->voucherPapers($user, 7, $purchase->voucher_id, $attached, __('file_center.papers.invoice'))]);
        })->values()->all();
    }

    /**
     * @param  Collection<int, Payroll>  $payrolls
     * @return list<FileFolder>
     */
    private function payrolls(User $user, Collection $payrolls): array
    {
        $attached = $this->attached($user, $payrolls->pluck('voucher_id')->all());

        return $payrolls->map(function (Payroll $payroll) use ($user, $attached): FileFolder {
            $name = ['project' => $payroll->project_code, 'month' => $payroll->month->format('m/Y')];
            $form = fn (int $step, string $form): FilePaper => FilePaper::form($step, __('voucher_files.sources.payroll_'.$form, $name),
                route(Navigation::routeName('payroll').'.print', ['payroll' => $payroll->id, 'form' => $form]));

            return $this->folder(self::PAYROLLS, $payroll, $payroll->project_code.' '.$payroll->month->format('Y-m'), __('payroll.statuses.'.$payroll->status), $payroll->project_code,
                Navigation::routeName('payroll'), 'payroll', [$form(1, 'summary'), $form(2, 'payslips'), ...$this->voucherPapers($user, 3, $payroll->voucher_id, $attached, __('file_center.papers.signed_payslips'))]);
        })->values()->all();
    }

    /**
     * @param  Collection<int, MicroLoan>  $files
     * @return list<FileFolder>
     */
    private function micro(User $user, Collection $files): array
    {
        $files->load(['quotes', 'purchases']);
        $attached = $this->attached($user, [...$files->pluck('closing_voucher_id')->all(), ...$files->flatMap(fn (MicroLoan $file) => $file->purchases->pluck('voucher_id'))->all()]);

        return $files->map(function (MicroLoan $file) use ($user, $attached): FileFolder {
            $form = fn (int $step, string $form): FilePaper => FilePaper::form($step, __('micro.forms.'.$form), route(Navigation::routeName('microfiles').'.print', ['file' => $file->id, 'form' => $form]));
            $scan = fn (int $step, string $label, string $kind, Model $row): FilePaper => (string) $row->getAttribute('stored_path') !== ''
                ? FilePaper::file($step, $label, route(Navigation::routeName('microfiles').'.document', ['kind' => $kind, 'id' => $row->getKey()]), $kind[0].$row->getKey(), (string) $row->getAttribute('original_name'), (string) $row->getAttribute('stored_path'))
                : FilePaper::missing($step, $label);
            $papers = [$form(1, 'purchase')];

            foreach ($file->quotes as $quote) {
                $papers[] = $scan(2, __('voucher_files.sources.supplier_quote', ['supplier' => $quote->supplier]), 'quote', $quote);
            }

            $papers[] = $form(3, 'order');

            foreach ($file->purchases->where('kind', MicroPurchase::INVOICE) as $invoice) {
                $papers[] = $scan(4, __('voucher_files.sources.micro_invoice', ['merchant' => (string) $invoice->merchant, 'number' => (string) $invoice->number]), 'invoice', $invoice);
            }

            if ($file->stage === MicroLoan::ACTIVE) {
                array_push($papers, $form(5, 'protocol'), $form(5, 'undertaking'), $form(5, 'bond'));
            }

            foreach (array_unique(array_filter([...$file->purchases->pluck('voucher_id')->all(), $file->closing_voucher_id])) as $voucherId) {
                array_push($papers, ...$this->voucherPapers($user, 6, $voucherId, $attached));
            }

            return $this->folder(self::MICRO, $file, trim($file->project_number.' '.$file->beneficiary), $file->label(), (string) $file->project_code, Navigation::routeName('microfiles'), 'file', $papers);
        })->values()->all();
    }

    /**
     * @param  Collection<int, LedgerRequest>  $requests
     * @return list<FileFolder>
     */
    private function requests(User $user, Collection $requests): array
    {
        if (Schema::hasTable('gl_request_quotes')) {
            $requests->load('quotes');
        }

        $vouchers = Schema::hasColumn('gl_vouchers', 'request_id') && $user->canOnScreen('vouchers')
            ? Voucher::query()->whereIn('request_id', $requests->modelKeys())->orderBy('id')->get(['id', 'request_id'])->groupBy('request_id')
            : collect();
        $attached = $this->attached($user, $vouchers->flatten()->pluck('id')->all());

        return $requests->map(function (LedgerRequest $request) use ($user, $vouchers, $attached): FileFolder {
            $papers = [FilePaper::form(1, __('voucher_files.sources.request', ['number' => $request->id]), route(Navigation::routeName('requests'), ['request' => $request->id]))];

            foreach ($request->relationLoaded('quotes') ? $request->quotes : [] as $quote) {
                $papers[] = FilePaper::file(2, __('voucher_files.sources.request_quote', ['name' => $quote->original_name]), route(Navigation::routeName('requests').'.quote', ['quote' => $quote->id]), 'q'.$quote->id, $quote->original_name, $quote->stored_path);
            }

            foreach ($vouchers->get($request->id) ?? [] as $voucher) {
                array_push($papers, ...$this->voucherPapers($user, 3, $voucher->id, $attached));
            }

            return $this->folder(self::REQUESTS, $request, '#'.$request->id.' '.$request->project_code, (string) $request->description, $request->project_code, Navigation::routeName('requests'), 'request', $papers);
        })->values()->all();
    }

    /**
     * @param  Collection<int, Contract>  $agreements
     * @return list<FileFolder>
     */
    private function agreements(User $user, Collection $agreements): array
    {
        $agreements->load(['projects', 'reports', 'receipts']);
        $versions = Schema::hasTable('gl_budget_versions')
            ? BudgetVersion::query()->whereIn('contract_id', $agreements->modelKeys())->where('number', '>', 1)->orderBy('number')->get()->groupBy('contract_id')
            : collect();
        $attached = $this->attached($user, $agreements->flatMap(fn (Contract $agreement) => $agreement->receipts->pluck('voucher_id'))->all());

        return $agreements->map(function (Contract $agreement) use ($user, $versions, $attached): FileFolder {
            $kept = fn (int $step, string $label, string $kind, ?string $path, ?string $name, array $more = []): FilePaper => (string) $path !== ''
                ? FilePaper::file($step, $label, route('funding.agreements.file', ['contract' => $agreement->id, 'kind' => $kind] + $more), $kind.($more['report'] ?? ''), (string) $name, (string) $path)
                : FilePaper::missing($step, $label);
            $papers = [];

            if ((string) $agreement->signed_file_path !== '' || $agreement->isApproved() || $agreement->isArchive()) {
                $papers[] = $kept(1, __('contracts.signed_file'), 'signed', $agreement->signed_file_path, $agreement->signed_file_name);
            }

            foreach ($versions->get($agreement->id) ?? [] as $version) {
                $label = __('file_center.papers.budget_version', ['number' => $version->number]);
                $papers[] = (string) $version->approval_file_path !== ''
                    ? FilePaper::file(2, $label, route('funding.agreements.version-file', ['contract' => $agreement->id, 'version' => $version->id]), 'v'.$version->id, (string) $version->approval_file_name, (string) $version->approval_file_path)
                    : FilePaper::missing(2, $label);
            }

            foreach ($agreement->receipts->pluck('voucher_id')->filter()->unique() as $voucherId) {
                array_push($papers, ...$this->voucherPapers($user, 3, (string) $voucherId, $attached));
            }

            // A report still owed is not missing: only one that was sent should have its file.
            foreach ($agreement->reports as $report) {
                if ((string) $report->file_path !== '' || $report->sent_on !== null) {
                    $papers[] = $kept(4, $this->reportLabel($report), 'report', $report->file_path, $report->file_name, ['report' => $report->id]);
                }
            }

            if ((string) $agreement->closing_file_path !== '' || $agreement->closing_requested_at !== null) {
                $papers[] = $kept(5, __('contracts.closing_file'), 'closing', $agreement->closing_file_path, $agreement->closing_file_name);
            }

            return $this->folder(self::AGREEMENTS, $agreement, $agreement->number.' '.$agreement->title, '', $agreement->projects->pluck('project_code')->implode(', '), 'funding.agreements.show', 'contract', $papers);
        })->values()->all();
    }

    /**
     * @param  Collection<int, Voucher>  $vouchers
     * @return list<FileFolder>
     */
    private function vouchers(User $user, Collection $vouchers): array
    {
        $vouchers->load('lines');
        $attached = $this->attached($user, $vouchers->pluck('id')->all());

        return $vouchers->map(fn (Voucher $voucher): FileFolder => $this->folder(
            self::VOUCHERS, $voucher, (string) $voucher->id, trim($voucher->type->label().' · '.$voucher->description, ' ·'), $voucher->lines->pluck('project_code')->filter()->unique()->implode(', '),
            Navigation::routeName('vouchers'), 'voucher',
            // Only money paid out needs its invoice; a transfer or an entry may have none.
            $this->voucherPapers($user, 1, (string) $voucher->id, $attached, $voucher->type === VoucherType::Payment ? __('file_center.papers.invoice') : null),
        ))->values()->all();
    }

    /**
     * Only the vouchers of these projects: one shared with another project shows that project's money too.
     *
     * @param  Builder<Voucher>  $query
     * @param  list<string>  $codes
     */
    private function withinProjects(Builder $query, array $codes): void
    {
        $query->whereHas('lines', fn (Builder $line) => $line->whereIn('project_code', $codes))
            ->whereDoesntHave('lines', fn (Builder $line) => $line->whereNotNull('project_code')->whereNotIn('project_code', $codes));
    }

    /** @param  list<FilePaper>  $papers */
    private function folder(string $kind, Model $operation, string $title, string $detail, string $project, string $route, string $parameter, array $papers): FileFolder
    {
        return new FileFolder($kind, (string) $operation->getKey(), trim($title), $detail, $project, $operation->getAttribute(self::KINDS[$kind][2]), route($route, [$parameter => $operation->getKey()]), $papers);
    }

    /**
     * A voucher's form and the files kept with it; when it keeps none and one is expected, that paper as missing.
     *
     * @param  array<string, list<VoucherAttachment>>  $attached
     * @return list<FilePaper>
     */
    private function voucherPapers(User $user, int $step, ?string $voucherId, array $attached, ?string $expected = null): array
    {
        if ($voucherId === null || ! array_key_exists($voucherId, $attached)) {
            return [];
        }

        $papers = [FilePaper::form($step, __('file_center.papers.voucher', ['number' => $voucherId]), route('entries.vouchers.print', ['voucher' => $voucherId]))];

        foreach ($attached[$voucherId] as $file) {
            $papers[] = FilePaper::file($step, __('file_center.papers.attached', ['number' => $voucherId, 'name' => $file->original_name]), route('entries.vouchers.file', ['voucher' => $voucherId, 'attachment' => $file->id]), 'a'.$file->id, $file->original_name, $file->stored_path);
        }

        if ($expected !== null && $attached[$voucherId] === []) {
            $papers[] = FilePaper::missing($step, $expected);
        }

        return $papers;
    }

    /**
     * The files kept with those of the vouchers the person may see, by voucher (an empty list for one that keeps none);
     * none for a person who does not see the vouchers. For a person limited to some projects, a voucher that touches
     * another project is left out.
     *
     * @param  array<int, mixed>  $voucherIds
     * @return array<string, list<VoucherAttachment>>
     */
    private function attached(User $user, array $voucherIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $voucherIds))));

        if ($ids === [] || ! $user->canOnScreen('vouchers')) {
            return [];
        }

        $limit = $this->access->limitedTo($user);
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $seen = Voucher::query()->whereIn('id', $chunk)
                ->when($limit !== null, fn (Builder $query) => $this->withinProjects($query, $limit ?? []))
                ->pluck('id')->all();
            $found += array_fill_keys($seen, []);

            foreach (VoucherAttachment::query()->whereIn('voucher_id', $seen)->orderBy('id')->get() as $file) {
                $found[$file->voucher_id][] = $file;
            }
        }

        return $found;
    }

    private function reportLabel(ContractReport $report): string
    {
        return __('file_center.papers.report', ['kind' => $report->kind->label(), 'from' => $report->period_from->format('d/m/Y'), 'to' => $report->period_to->format('d/m/Y')]);
    }
}
