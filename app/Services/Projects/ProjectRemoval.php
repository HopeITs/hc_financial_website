<?php

namespace App\Services\Projects;

use App\Models\ContractProject;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Contracts\ContractAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting or stopping a project (finance request of 2026-12-03).
 *
 * A project that money has passed through (a voucher, a request, a purchase, a micro loan, a payroll, a revenue sheet or
 * a fixed asset points at it) is never deleted: the reports and the balances need it. It can be stopped instead: it
 * leaves every list a person chooses a project from (GlProject::inUse()) and stays in the reports.
 *
 * A project nothing like that points at is deleted with what was only set up for it: its budget lines, its shares of
 * agreements (written to each agreement's trail), its salary splits, recurring payments and price lists, the users'
 * access to it and the links of HC HR's places to it. The staff on it stay on the register, waiting for a project.
 */
class ProjectRemoval
{
    /** Records with money in them: any of them keeps the project. Table => what it is, for the message. */
    public const HISTORY = [
        'gl_voucher_lines' => 'vouchers',
        'gl_requests' => 'requests',
        'gl_purchases' => 'purchases',
        'gl_micro_loans' => 'loans',
        'gl_payrolls' => 'payrolls',
        'gl_revenue_sheets' => 'revenues',
        'gl_assets' => 'assets',
    ];

    /** What was only set up for the project, deleted with it. Table => what it is, for the preview. */
    public const SETUP = [
        'gl_budget_lines' => 'budget_lines',
        'gl_contract_projects' => 'shares',
        'gl_payroll_splits' => 'splits',
        'gl_recurring_payments' => 'recurring',
        'gl_revenue_items' => 'price_list',
        'web_user_projects' => 'users',
        'gl_hr_project_links' => 'hr_links',
    ];

    public function __construct(private readonly ContractAuditTrail $trail) {}

    /**
     * How many records of each kind point at the project.
     *
     * @return array{history: array<string, int>, setup: array<string, int>, staff: int}
     */
    public function usage(string $code): array
    {
        $count = fn (string $table): int => $this->has($table) ? DB::table($table)->where('project_code', $code)->count() : 0;

        return [
            'history' => array_filter(array_map(fn (string $table): int => $count($table), array_flip(self::HISTORY))),
            'setup' => array_filter(array_map(fn (string $table): int => $count($table), array_flip(self::SETUP))),
            'staff' => $count('gl_staff'),
        ];
    }

    /** A project money has passed through cannot be deleted, only stopped. */
    public function canDelete(string $code): bool
    {
        return $this->usage($code)['history'] === [];
    }

    /**
     * Deletes the project with what was only set up for it.
     *
     * @throws ProjectRemovalException when money has passed through it
     */
    public function delete(GlProject $project, User $by): void
    {
        $usage = $this->usage($project->code);
        if ($usage['history'] !== []) {
            throw new ProjectRemovalException($usage['history']);
        }

        DB::transaction(function () use ($project, $by): void {
            $code = $project->code;

            // Its shares leave their agreements, each written to the agreement's trail.
            foreach (ContractProject::query()->with('contract')->where('project_code', $code)->get() as $share) {
                if ($share->contract !== null) {
                    $lines = $this->has('gl_budget_lines') ? DB::table('gl_budget_lines')->where('project_code', $code)->count() : 0;
                    $this->trail->shareRemoved($share->contract, $code, (string) $project->name, (string) $share->amount, $lines, $by);
                }
                $share->delete();
            }

            // What points at its budget lines first (salary splits and recurring payments may not lose their line),
            // the budget lines last: in the other order the database refuses (finance report of 2026-12-11).
            $tables = array_diff(array_keys(self::SETUP), ['gl_contract_projects', 'gl_budget_lines']);
            foreach ([...$tables, 'gl_budget_lines'] as $table) {
                if ($this->has($table)) {
                    DB::table($table)->where('project_code', $code)->delete();
                }
            }

            // The staff stay on the register, waiting for another project.
            if ($this->has('gl_staff')) {
                $waiting = ['project_code' => ''];
                if (Schema::hasColumn('gl_staff', 'project_source')) {
                    $waiting += ['project_source' => null, 'project_options' => null, 'project_review' => false];
                }
                DB::table('gl_staff')->where('project_code', $code)->update($waiting);
            }

            $project->delete();
        });
    }

    /** Takes the project out of every list a person chooses a project from; its entries stay in the reports. */
    public function stop(GlProject $project, User $by): void
    {
        $project->update(['stopped_at' => now(), 'stopped_by' => (int) $by->getKey()]);
    }

    public function reactivate(GlProject $project): void
    {
        $project->update(['stopped_at' => null, 'stopped_by' => null]);
    }

    private function has(string $table): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, 'project_code');
    }
}
