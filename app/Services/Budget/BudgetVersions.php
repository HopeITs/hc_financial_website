<?php

namespace App\Services\Budget;

use App\Enums\RoleId;
use App\Models\BudgetVersion;
use App\Models\BudgetVersionLine;
use App\Models\Contract;
use App\Models\GlBudgetLine;
use App\Models\User;
use App\Services\Contracts\ContractFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The versions of an agreement's budget (finance decision of 2026-11-16): number 1 is the original, each later one a
 * revision. A version is a copy of the agreement's budget lines as they stand when it is saved. A revision needs a
 * reason and the donor's written approval; every version is approved by the Financial Manager. The budget lines stay
 * editable in between, and the agreement shows when they differ from the latest approved version.
 */
class BudgetVersions
{
    public function __construct(private readonly ContractFiles $files) {}

    /**
     * Saves the agreement's current budget as its next version.
     *
     * @throws BudgetDecisionException
     */
    public function save(Contract $contract, User $by, ?string $reason = null, ?UploadedFile $donorApproval = null): BudgetVersion
    {
        $lines = $this->currentLines($contract);
        $number = (int) BudgetVersion::query()->where('contract_id', $contract->id)->max('number') + 1;
        $reason = trim((string) $reason);

        if ($lines->isEmpty()) {
            throw new BudgetDecisionException(__('budget.problem_no_lines'));
        }

        if (BudgetVersion::query()->where('contract_id', $contract->id)->whereNull('approved_at')->exists()) {
            throw new BudgetDecisionException(__('budget.problem_version_waiting'));
        }

        if ($number > 1 && ($reason === '' || $donorApproval === null)) {
            throw new BudgetDecisionException(__('budget.problem_revision_needs'));
        }

        if ($number > 1 && ! $this->differsFromLatest($contract)) {
            throw new BudgetDecisionException(__('budget.problem_no_change'));
        }

        $stored = $donorApproval !== null ? $this->files->store($contract->id, $donorApproval) : null;

        try {
            return DB::transaction(function () use ($contract, $by, $reason, $lines, $number, $stored): BudgetVersion {
                $version = BudgetVersion::query()->create([
                    'contract_id' => $contract->id,
                    'number' => $number,
                    'reason' => $reason !== '' ? $reason : null,
                    'approval_file_path' => $stored['path'] ?? null,
                    'approval_file_name' => $stored['name'] ?? null,
                    'created_by' => $by->getKey(),
                ]);

                foreach ($lines as $line) {
                    BudgetVersionLine::query()->create([
                        'version_id' => $version->id,
                        'budget_line_key' => $line->key,
                        'project_code' => $line->project_code,
                        'name' => $line->name,
                        'category' => $this->hasCategories() ? $line->category : null,
                        'account_code' => $line->account_code,
                        'amount' => $line->budget,
                        'currency' => $line->currency,
                    ]);
                }

                return $version;
            });
        } catch (\Throwable $failure) {
            $this->files->forget($stored['path'] ?? null);

            throw $failure;
        }
    }

    /** @throws BudgetDecisionException */
    public function approve(BudgetVersion $version, User $manager): void
    {
        if (! $manager->isSuperUser() && ! in_array(RoleId::FinancialManager, $manager->roleIds(), true)) {
            throw new BudgetDecisionException(__('budget.problem_fm_only'));
        }

        if ($version->isApproved()) {
            throw new BudgetDecisionException(__('budget.problem_version_approved'));
        }

        $version->update(['approved_by' => $manager->getKey(), 'approved_at' => now()]);
    }

    /** A version still waiting for approval is withdrawn by deleting it, with its copy of the donor's approval. */
    public function withdraw(BudgetVersion $version): void
    {
        if ($version->isApproved()) {
            throw new BudgetDecisionException(__('budget.problem_version_approved'));
        }

        $this->files->forget($version->approval_file_path);
        $version->delete();
    }

    /** The latest approved version, or null. */
    public function latestApproved(Contract $contract): ?BudgetVersion
    {
        return BudgetVersion::query()->where('contract_id', $contract->id)->whereNotNull('approved_at')->orderByDesc('number')->first();
    }

    /** Whether the budget lines differ from the latest approved version (any line added, removed, renamed or re-priced). */
    public function differsFromLatest(Contract $contract): bool
    {
        $latest = $this->latestApproved($contract);

        if ($latest === null) {
            return false;
        }

        $saved = $latest->lines()->get()->mapWithKeys(fn (BudgetVersionLine $line): array => [$line->budget_line_key => $line->account_code.'|'.$this->money($line->amount)])->sortKeys()->all();
        $now = $this->currentLines($contract)->mapWithKeys(fn (GlBudgetLine $line): array => [$line->key => $line->account_code.'|'.$this->money($line->budget)])->sortKeys()->all();

        return $saved !== $now;
    }

    /**
     * Each budget line key with its amount in the original version and in the latest approved version.
     *
     * @return array{original: array<string, string>, approved: array<string, string>, original_number: int|null, approved_number: int|null}
     */
    public function compare(Contract $contract): array
    {
        $original = BudgetVersion::query()->where('contract_id', $contract->id)->where('number', 1)->whereNotNull('approved_at')->first();
        $latest = $this->latestApproved($contract);
        $amounts = fn (?BudgetVersion $version): array => $version === null ? [] : $version->lines()->get()
            ->mapWithKeys(fn (BudgetVersionLine $line): array => [$line->budget_line_key => $this->money($line->amount)])->all();

        return [
            'original' => $amounts($original),
            'approved' => $amounts($latest),
            'original_number' => $original?->number,
            'approved_number' => $latest?->number,
        ];
    }

    /** @return Collection<int, GlBudgetLine> the agreement's budget lines today */
    private function currentLines(Contract $contract): Collection
    {
        return GlBudgetLine::query()
            ->whereIn('project_code', $contract->projects()->pluck('project_code'))
            ->orderBy('project_code')->orderBy('name')
            ->get();
    }

    private function hasCategories(): bool
    {
        return Schema::hasColumn('gl_budget_lines', 'category');
    }

    /** @return numeric-string */
    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
