<?php

namespace App\Services\Budget;

use App\Enums\AccountClass;
use App\Enums\FundSource;
use App\Enums\RoleId;
use App\Enums\VoucherStatus;
use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\GlBudgetLine;
use App\Models\GlProject;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherAudit;
use App\Models\VoucherBudgetDecision;
use App\Models\VoucherLine;
use App\Services\Ledger\Currencies;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Budget control on approval (finance decisions of 2026-11-16 and 2026-12-16).
 *
 * A pending voucher has a budget exception when:
 * - it takes a budget line past its budget (an **overrun**): what approved vouchers already spent on the line, plus what
 *   this voucher spends on it, is more than the line's budget, both in the line's currency; or
 * - it spends on a project of an agreement (a project with budget lines) on an expense line that names **no budget
 *   line** (an **outside** spend). CHC's own funds (CORE) are not an agreement and never count.
 *
 * Such a voucher can be saved, but it is approved only once the Financial Manager has written a decision with a reason
 * for each exception. An outside spend then either stays on the agreement (it shows in the donor report as spent
 * outside the budget) or moves to CHC's own funds: every line of the voucher on that project goes to CORE.
 */
class BudgetControl
{
    /** CHC's own, unrestricted funds. */
    public const CORE_PROJECT = 'CORE';

    public function __construct(private readonly Currencies $currencies) {}

    /**
     * The budget exceptions of a voucher, whether decided or not.
     *
     * @return list<array{kind: string, match: string, budget_line_key: string|null, project_code: string|null, account_code: string|null, amount: string, currency: string, budget: string|null, spent: string|null}>
     */
    public function exceptions(Voucher $voucher): array
    {
        $voucher->loadMissing('lines.account');
        $expenseLines = $voucher->lines->filter(fn (VoucherLine $line): bool => $line->account?->class === AccountClass::Expenses);

        return [...$this->overruns($voucher, $expenseLines->all()), ...$this->outsideSpends($expenseLines->all())];
    }

    /**
     * The exceptions still waiting for the Financial Manager's decision.
     *
     * @return list<array{kind: string, match: string, budget_line_key: string|null, project_code: string|null, account_code: string|null, amount: string, currency: string, budget: string|null, spent: string|null}>
     */
    public function undecided(Voucher $voucher): array
    {
        $decided = VoucherBudgetDecision::query()->where('voucher_id', $voucher->id)->get()->map->matchKey()->all();

        return array_values(array_filter($this->exceptions($voucher), fn (array $exception): bool => ! in_array($exception['match'], $decided, true)));
    }

    /** The Financial Manager decides budget exceptions (and the super user, for tests). */
    public function mayDecide(User $user): bool
    {
        return $user->isSuperUser() || in_array(RoleId::FinancialManager, $user->roleIds(), true);
    }

    /**
     * Records the Financial Manager's decision on every undecided exception of a pending voucher. `$choices` gives, for
     * each outside spend (by its match key), `keep` or `core`; an overrun is always kept. Moving to CORE is refused when
     * the voucher spends on more than one project, since its lines could not all move together.
     *
     * @param  array<string, string>  $choices
     *
     * @throws BudgetDecisionException
     */
    public function decide(Voucher $voucher, User $manager, string $reason, array $choices = []): void
    {
        $reason = trim($reason);

        if (! $this->mayDecide($manager)) {
            throw new BudgetDecisionException(__('budget.problem_fm_only'));
        }

        if ($voucher->status !== VoucherStatus::PendingApproval || $voucher->trashed()) {
            throw new BudgetDecisionException(__('budget.problem_not_pending'));
        }

        if ($reason === '') {
            throw new BudgetDecisionException(__('budget.problem_reason'));
        }

        $undecided = $this->undecided($voucher);

        if ($undecided === []) {
            throw new BudgetDecisionException(__('budget.problem_nothing'));
        }

        // Moving an outside spend to CORE moves every line of its project, so every exception of that project goes with it.
        $toCore = collect($undecided)
            ->filter(fn (array $exception): bool => $exception['kind'] === VoucherBudgetDecision::OUTSIDE && ($choices[$exception['match']] ?? '') === VoucherBudgetDecision::CORE)
            ->pluck('project_code')->unique()->values()->all();

        DB::transaction(function () use ($voucher, $manager, $reason, $toCore, $undecided): void {
            if ($toCore !== []) {
                $this->moveToCore($voucher, $toCore);
            }

            foreach ($undecided as $exception) {
                $decision = in_array($exception['project_code'], $toCore, true) ? VoucherBudgetDecision::CORE : VoucherBudgetDecision::KEEP;

                VoucherBudgetDecision::query()->create([
                    'voucher_id' => $voucher->id,
                    'kind' => $exception['kind'],
                    'budget_line_key' => $exception['budget_line_key'],
                    'project_code' => $exception['project_code'],
                    'account_code' => $exception['account_code'],
                    'amount' => $exception['amount'],
                    'currency' => $exception['currency'],
                    'decision' => $decision,
                    'reason' => $reason,
                    'decided_by' => $manager->getKey(),
                ]);

                VoucherAudit::query()->create([
                    'voucher_id' => $voucher->id,
                    'action' => 'budget_decision',
                    'field' => $exception['kind'],
                    'old_value' => $exception['budget_line_key'] ?? $exception['project_code'].' '.$exception['account_code'],
                    'new_value' => $decision,
                    'reason' => $reason,
                    'changed_by' => $manager->getKey(),
                ]);
            }
        });
    }

    /**
     * Each budget line this voucher takes past its budget.
     *
     * @param  list<VoucherLine>  $expenseLines
     * @return list<array{kind: string, match: string, budget_line_key: string, project_code: string, account_code: string, amount: string, currency: string, budget: string, spent: string}>
     */
    private function overruns(Voucher $voucher, array $expenseLines): array
    {
        $byKey = collect($expenseLines)->filter(fn (VoucherLine $line): bool => $line->budget_line_key !== null)->groupBy('budget_line_key');

        if ($byKey->isEmpty()) {
            return [];
        }

        $budgetLines = GlBudgetLine::query()->with('project')->whereIn('key', $byKey->keys()->all())->get()->keyBy('key');
        $approved = DB::table('gl_voucher_lines as l')
            ->join('gl_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.status', VoucherStatus::Approved->value)
            ->whereNull('v.deleted_at')
            ->where('v.id', '!=', $voucher->id)
            ->whereIn('l.budget_line_key', $byKey->keys()->all())
            ->get(['l.budget_line_key', 'l.currency', 'l.donor_currency', 'l.debit_orig', 'l.credit_orig', 'l.debit_donor', 'l.credit_donor', 'l.debit_usd', 'l.credit_usd'])
            ->groupBy('budget_line_key');

        $overruns = [];

        foreach ($byKey as $key => $lines) {
            $budgetLine = $budgetLines->get($key);
            if ($budgetLine === null) {
                continue;
            }

            $adding = $this->sumInLineCurrency($budgetLine, $lines->map(fn (VoucherLine $line): stdClass => (object) $line->only(['currency', 'donor_currency', 'debit_orig', 'credit_orig', 'debit_donor', 'credit_donor', 'debit_usd', 'credit_usd']))->all());
            $spent = $this->sumInLineCurrency($budgetLine, $approved->get($key, collect())->all());

            if ($adding === null || $spent === null || bccomp($adding, '0', 2) <= 0) {
                continue;
            }

            $budget = $this->money($budgetLine->budget);

            if (bccomp(bcadd($spent, $adding, 2), $budget, 2) > 0) {
                $overruns[] = [
                    'kind' => VoucherBudgetDecision::OVERRUN,
                    'match' => 'overrun|'.$key,
                    'budget_line_key' => (string) $key,
                    'project_code' => $budgetLine->project_code,
                    'account_code' => $budgetLine->account_code,
                    'amount' => $adding,
                    'currency' => $budgetLine->currency,
                    'budget' => $budget,
                    'spent' => $spent,
                ];
            }
        }

        return $overruns;
    }

    /**
     * Each project and account this voucher spends on, with no budget line, on a project that has budget lines.
     *
     * @param  list<VoucherLine>  $expenseLines
     * @return list<array{kind: string, match: string, budget_line_key: null, project_code: string, account_code: string, amount: string, currency: string, budget: null, spent: null}>
     */
    private function outsideSpends(array $expenseLines): array
    {
        $outside = collect($expenseLines)->filter(fn (VoucherLine $line): bool => $line->budget_line_key === null
            && $line->project_code !== null && $line->project_code !== self::CORE_PROJECT);

        if ($outside->isEmpty()) {
            return [];
        }

        $budgeted = GlBudgetLine::query()->whereIn('project_code', $outside->pluck('project_code')->unique()->all())->distinct()->pluck('project_code')->all();
        $spends = [];

        foreach ($outside->filter(fn (VoucherLine $line): bool => in_array($line->project_code, $budgeted, true))->groupBy(fn (VoucherLine $line): string => $line->project_code.'|'.$line->account_code) as $group => $lines) {
            $usd = $lines->reduce(fn (string $sum, VoucherLine $line): string => bcadd($sum, bcsub($this->money($line->debit_usd), $this->money($line->credit_usd), 2), 2), '0.00');

            if (bccomp($usd, '0', 2) <= 0) {
                continue;
            }

            [$project, $account] = explode('|', (string) $group, 2);
            $spends[] = [
                'kind' => VoucherBudgetDecision::OUTSIDE,
                'match' => 'outside|'.$project.'|'.$account,
                'budget_line_key' => null,
                'project_code' => $project,
                'account_code' => $account,
                'amount' => $usd,
                'currency' => Currencies::BASE,
                'budget' => null,
                'spent' => null,
            ];
        }

        return $spends;
    }

    /**
     * Moves every line of the voucher on these projects to CHC's own funds, so the spend and the money that pays it
     * move together. Refused when the voucher also touches a project that stays.
     *
     * @param  list<string>  $projectCodes
     *
     * @throws BudgetDecisionException
     */
    private function moveToCore(Voucher $voucher, array $projectCodes): void
    {
        if (! GlProject::query()->whereKey(self::CORE_PROJECT)->exists()) {
            throw new BudgetDecisionException(__('budget.problem_no_core'));
        }

        $projects = $voucher->lines()->whereNotNull('project_code')->distinct()->pluck('project_code')->all();

        if (array_values(array_diff($projects, [...$projectCodes, self::CORE_PROJECT])) !== []) {
            throw new BudgetDecisionException(__('budget.problem_core_many_projects'));
        }

        $voucher->lines()->whereIn('project_code', $projectCodes)->get()->each(function (VoucherLine $line): void {
            $line->update([
                'project_code' => self::CORE_PROJECT,
                'budget_line_key' => null,
                'fund_source' => $line->fund_source === null ? null : FundSource::ChcOwnFunds->value,
            ]);
        });

        $voucher->unsetRelation('lines');
    }

    /**
     * Debits minus credits of some voucher lines, in a budget line's currency: a line's own amount when it is in that
     * currency, else its donor amount when the donor currency is that currency, else its dollar amount at the fixed rate
     * of the agreement that covers the project (or the project's donor rate). Null when no rate is known.
     *
     * @param  list<stdClass|object>  $rows
     * @return numeric-string|null
     */
    private function sumInLineCurrency(GlBudgetLine $budgetLine, array $rows): ?string
    {
        $sum = '0.00';

        foreach ($rows as $row) {
            $net = fn (string $side): string => bcsub($this->money($row->{'debit_'.$side} ?? 0), $this->money($row->{'credit_'.$side} ?? 0), 2);

            if ($row->currency === $budgetLine->currency) {
                $amount = $net('orig');
            } elseif (($row->donor_currency ?? null) === $budgetLine->currency) {
                $amount = $net('donor');
            } else {
                $amount = $this->fromUsd($budgetLine, $net('usd'));
                if ($amount === null) {
                    return null;
                }
            }

            $sum = bcadd($sum, $amount, 2);
        }

        return $sum;
    }

    /** @return numeric-string|null */
    private function fromUsd(GlBudgetLine $budgetLine, string $usd): ?string
    {
        if ($budgetLine->currency === Currencies::BASE) {
            return $usd;
        }

        $rate = Contract::query()
            ->whereIn('id', ContractProject::query()->where('project_code', $budgetLine->project_code)->select('contract_id'))
            ->where('currency', $budgetLine->currency)
            ->orderByDesc('id')
            ->value('fixed_rate');

        if ($rate !== null && bccomp((string) $rate, '0', 6) > 0) {
            return $this->currencies->fromUsd($budgetLine->currency, $usd, (string) $rate);
        }

        $project = $budgetLine->project;
        if ($project !== null && $project->donor_currency === $budgetLine->currency && bccomp((string) $project->donor_rate, '0', 6) > 0) {
            return $this->currencies->fromUsd($budgetLine->currency, $usd, (string) $project->donor_rate);
        }

        return null;
    }

    /** @return numeric-string */
    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
