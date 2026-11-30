<?php

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\GlBudgetLine;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The budget of each project of an agreement (finance decision of 2026-11-17): its budget lines, each tied to one
 * expense account, in the agreement's currency. They are the ledger's own budget lines (`gl_budget_lines`), so entries
 * and requests can post to them. A line that an entry, a request or a payroll split already uses is never removed.
 * The budget stays open to changes after approval, so that a budget approved without matching can be matched later.
 */
class ContractBudgets
{
    /** The tables whose rows point at a budget line. */
    private const USED_BY = ['gl_voucher_lines', 'gl_request_lines', 'gl_payroll_splits'];

    /** A budget line's key, as the ledger writes it: the project code and the line name. */
    public static function key(string $projectCode, string $name): string
    {
        return $projectCode.'|'.trim($name);
    }

    public function __construct(private readonly ContractAuditTrail $trail) {}

    /** Adds one budget line and writes it to the agreement's audit trail, both or neither. */
    public function add(Contract $contract, string $projectCode, string $name, string $accountCode, string $amount, User $by, string $source = 'form', ?string $category = null): GlBudgetLine
    {
        $contract->loadMissing('donor');

        return DB::transaction(function () use ($contract, $projectCode, $name, $accountCode, $amount, $by, $source, $category): GlBudgetLine {
            $line = GlBudgetLine::query()->create([
                'key' => self::key($projectCode, $name),
                'project_code' => $projectCode,
                'donor' => $contract->donor->name_en,
                'name' => trim($name),
                'account_code' => $accountCode,
                'budget' => $amount,
                'currency' => $contract->currency,
                // The donor's budget category (2026-11-26), once its column exists.
                ...($this->hasCategories() ? ['category' => $this->category($category)] : []),
            ]);

            $this->trail->lineAdded($contract, $line, $by, $source);

            return $line;
        });
    }

    /**
     * A whole budget at once (an import from Excel, checked by the person): all lines are saved, or none. Each line is in
     * the audit trail, with one entry for the import itself.
     *
     * @param  list<array{name: string, account: string, amount: string, category?: string}>  $lines
     */
    public function addMany(Contract $contract, string $projectCode, array $lines, User $by): int
    {
        return DB::transaction(function () use ($contract, $projectCode, $lines, $by): int {
            foreach ($lines as $line) {
                $this->add($contract, $projectCode, $line['name'], $line['account'], $line['amount'], $by, 'excel', $line['category'] ?? null);
            }

            $this->trail->budgetImported($contract, $projectCode, $lines, $by);

            return count($lines);
        });
    }

    /**
     * Sets the budget category of a line (finance request of 2026-11-26): it groups lines in the donor's report and
     * changes no amount, so it stays open on a used line.
     */
    public function setCategory(GlBudgetLine $line, ?string $category): void
    {
        if ($this->hasCategories()) {
            $line->update(['category' => $this->category($category)]);
        }
    }

    public function hasCategories(): bool
    {
        return Schema::hasColumn('gl_budget_lines', 'category');
    }

    private function category(?string $category): ?string
    {
        $category = trim((string) $category);

        return $category === '' ? null : mb_substr($category, 0, 200);
    }

    /**
     * Changes a budget line (finance request of 2026-11-30): its amount and category always; its name, account and
     * project only while no entry, request or payroll uses it, since they make its key and what it posts to. Moving it
     * to another project of the agreement gives it that project's key. Written to the audit trail, both or neither.
     *
     * @param  array{name: string, account: string, amount: string, category?: string, project: string}  $changes
     *
     * @throws ContractException
     */
    public function change(Contract $contract, GlBudgetLine $line, array $changes, User $by): GlBudgetLine
    {
        $name = trim($changes['name']);
        $project = $changes['project'];
        $moving = $name !== $line->name || $project !== $line->project_code || $changes['account'] !== $line->account_code;

        if ($moving && $this->isUsed($line)) {
            throw new ContractException([__('contracts.budget_line_used_fixed')]);
        }

        $newKey = self::key($project, $name);
        if ($newKey !== $line->key && GlBudgetLine::query()->whereKey($newKey)->exists()) {
            throw new ContractException([__('contracts.budget_line_exists')]);
        }

        $before = ['name' => $line->name, 'account' => $line->account_code, 'amount' => (string) $line->budget, 'currency' => $line->currency, 'project' => $line->project_code];

        return DB::transaction(function () use ($contract, $line, $changes, $by, $name, $project, $newKey, $before): GlBudgetLine {
            $values = [
                'budget' => $changes['amount'],
                ...($this->hasCategories() && array_key_exists('category', $changes) ? ['category' => $this->category($changes['category'])] : []),
            ];

            if ($newKey !== $line->key) {
                // The key is the line's primary key: a moved or renamed line is the same line under its new key.
                $copy = $line->replicate();
                $copy->fill([...$values, 'key' => $newKey, 'project_code' => $project, 'name' => $name, 'account_code' => $changes['account']]);
                $oldKey = $line->key;
                $line->delete();
                $copy->save();
                if (Schema::hasTable('gl_budget_line_notes')) {
                    DB::table('gl_budget_line_notes')->where('budget_line_key', $oldKey)->update(['budget_line_key' => $newKey]);
                }
                $line = $copy;
            } else {
                $line->update([...$values, 'account_code' => $changes['account']]);
            }

            $this->trail->lineChanged($contract, $line->refresh(), $before, $by);

            return $line;
        });
    }

    /** Removes an unused budget line and writes it to the audit trail, both or neither. */
    public function remove(Contract $contract, GlBudgetLine $line, User $by): void
    {
        DB::transaction(function () use ($contract, $line, $by): void {
            $this->trail->lineRemoved($contract, $line, $by);
            $line->delete();
        });
    }

    /**
     * The projects of an agreement whose budget lines do not add up to their share. Approval is not blocked by it
     * (finance decision of 2026-11-17): the agreement is approved with a "needs budget matching" mark instead.
     *
     * @return list<array{project: string, total: string, share: string}>
     */
    public function mismatches(Contract $contract): array
    {
        $shares = $contract->projects()->get(['project_code', 'amount']);
        $totals = $this->totals($shares->pluck('project_code')->all());

        return array_values($shares
            ->map(fn (ContractProject $share): array => ['project' => $share->project_code, 'total' => $totals[$share->project_code] ?? '0.00', 'share' => (string) $share->amount])
            ->filter(fn (array $row): bool => bccomp($row['total'], $row['share'], 2) !== 0)
            ->all());
    }

    /**
     * Which of these agreements have a project whose budget does not add up to its share, in two queries.
     *
     * @param  Collection<int, Contract>  $contracts
     * @return list<int>
     */
    public function mismatchedIds(Collection $contracts): array
    {
        $shares = ContractProject::query()->whereIn('contract_id', $contracts->pluck('id'))->get(['contract_id', 'project_code', 'amount']);
        $totals = $this->totals($shares->pluck('project_code')->unique()->all());

        return array_values($shares
            ->filter(fn (ContractProject $share): bool => bccomp($totals[$share->project_code] ?? '0.00', (string) $share->amount, 2) !== 0)
            ->pluck('contract_id')->unique()->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @param  list<string>  $projectCodes
     * @return array<string, string> project code => total of its budget lines
     */
    private function totals(array $projectCodes): array
    {
        return GlBudgetLine::query()->whereIn('project_code', $projectCodes)
            ->get(['project_code', 'budget'])
            ->groupBy('project_code')
            ->map(fn (Collection $lines): string => array_reduce($lines->pluck('budget')->all(), fn (string $sum, mixed $amount): string => bcadd($sum, (string) $amount, 2), '0.00'))
            ->all();
    }

    public function isUsed(GlBudgetLine $line): bool
    {
        foreach (self::USED_BY as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('budget_line_key', $line->key)->exists()) {
                return true;
            }
        }

        return false;
    }
}
