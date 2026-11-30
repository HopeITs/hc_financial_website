<?php

namespace App\Services\Excel\Datasets;

use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\GlProgram;
use App\Models\User;
use App\Services\Contracts\ContractProjectRows;
use App\Services\Excel\ExcelDataset;
use App\Services\Projects\ProjectAccess;

/**
 * One agreement's projects to and from Excel (context `contract`, finance request of 2026-11-30): a project already in
 * the ledger is linked with its share, a new code with its name is created inside the agreement. As on the screen, the
 * projects of an approved agreement are fixed: its file is refused whole.
 */
class AgreementProjectsExcel extends ExcelDataset
{
    public function __construct(
        private readonly ProjectAccess $access,
        private readonly ContractProjectRows $projectRows,
    ) {}

    public function screen(): string
    {
        return 'contracts';
    }

    public function importAction(): string
    {
        return 'edit';
    }

    public function fileName(): string
    {
        return 'agreement-projects';
    }

    public function columns(): array
    {
        return ContractProjectRows::COLUMNS;
    }

    public function exportRows(array $context): iterable
    {
        return $this->projectRows->rows($this->contract($context));
    }

    public function exampleRows(array $context): array
    {
        return [['PRJ-01', 'Project name', '', '', 70000]];
    }

    public function referenceSheets(array $context): array
    {
        return [
            __('excel.sheet.programs') => [
                'headings' => [__('excel.col.name_ar'), __('excel.col.name_en')],
                'rows' => GlProgram::query()->orderBy('name_ar')->get()->map(fn (GlProgram $program): array => [$program->name_ar, $program->name_en])->all(),
            ],
        ];
    }

    protected function check(array $cells, array $before, User $user, array $context): array
    {
        $contract = $this->contract($context);
        $problems = $this->projectRows->problems($cells, array_map(fn (array $earlier): string => mb_strtoupper(trim($earlier['project'])), $before));

        if ($contract->isApproved() || ! $contract->isOpen()) {
            array_unshift($problems, __('contracts.problem_locked'));
        }

        $linked = ContractProject::query()->where('contract_id', $contract->id)->where('project_code', mb_strtoupper($cells['project']))->exists();

        return ['action' => $linked ? 'update' : 'new', 'problems' => $problems];
    }

    protected function saveRow(array $cells, User $user, array $context): void
    {
        $this->projectRows->save($this->contract($context), $cells);
    }

    /** The agreement of the context, when the signed-in person may see it. */
    private function contract(array $context): Contract
    {
        $user = auth()->user();

        return Contract::query()
            ->visibleTo($user instanceof User ? $this->access->limitedTo($user) : [])
            ->findOrFail((int) ($context['contract'] ?? 0));
    }
}
