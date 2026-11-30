<?php

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\GlCity;
use App\Models\GlProgram;
use App\Models\GlProject;
use Illuminate\Support\Facades\Schema;

/**
 * One project of an agreement read from Excel (finance request of 2026-11-30): a project code already in the ledger is
 * linked to the agreement with its share; a new code, with its name, creates the project inside the agreement as the
 * agreement page does. The program is its Arabic or English name, and is optional.
 */
class ContractProjectRows
{
    /** @var list<string> the cells of a project row, in order */
    public const COLUMNS = ['project', 'project_name', 'city', 'program', 'amount'];

    public function __construct(private readonly ContractProjects $projects) {}

    /**
     * What is wrong in one project row.
     *
     * @param  array<string, string>  $cells
     * @param  list<string>  $codesBefore  the project codes already read for the same agreement
     * @return list<string>
     */
    public function problems(array $cells, array $codesBefore): array
    {
        $code = ContractProjects::normalCode($cells['project'] ?? '');
        $problems = [];

        if (preg_match('/^[A-Z0-9_-]{1,16}$/', $code) !== 1) {
            $problems[] = __('excel.bad_project_code');
        } elseif (! GlProject::query()->whereKey($code)->exists() && trim($cells['project_name'] ?? '') === '') {
            $problems[] = __('excel.project_name_needed', ['code' => $code]);
        }

        $city = trim($cells['city'] ?? '');
        if ($city !== '' && ! in_array($city, GlCity::activeNames(), true)) {
            $problems[] = __('excel.bad_city', ['city' => $city]);
        }

        if (trim($cells['program'] ?? '') !== '' && $this->program($cells['program']) === null) {
            $problems[] = __('excel.bad_program', ['program' => trim($cells['program'])]);
        }

        $amount = str_replace(',', '', trim($cells['amount'] ?? ''));
        if (! is_numeric($amount) || (float) $amount <= 0) {
            $problems[] = __('excel.bad_amount');
        }

        if ($code !== '' && in_array($code, $codesBefore, true)) {
            $problems[] = __('excel.twice');
        }

        return $problems;
    }

    /**
     * Links or creates the project of a row that {@see problems()} found right.
     *
     * @param  array<string, string>  $cells
     */
    public function save(Contract $contract, array $cells): void
    {
        $code = ContractProjects::normalCode($cells['project']);
        $amount = str_replace(',', '', trim($cells['amount']));
        $city = trim($cells['city'] ?? '');

        if (GlProject::query()->whereKey($code)->exists()) {
            ContractProject::query()->updateOrCreate(['contract_id' => $contract->id, 'project_code' => $code], ['amount' => $amount]);
        } else {
            $this->projects->create($contract, ['code' => $code, 'name' => trim($cells['project_name']), 'city' => $city !== '' ? $city : null, 'amount' => $amount]);
        }

        $program = trim($cells['program'] ?? '') !== '' ? $this->program($cells['program']) : null;
        if ($program !== null && Schema::hasColumn('gl_projects', 'program_id')) {
            GlProject::query()->whereKey($code)->update(['program_id' => $program->id]);
        }
    }

    /**
     * The cells of a row, by column, from the cells of a sheet row that starts at the given column.
     *
     * @param  list<mixed>  $cells
     * @return array<string, string>
     */
    public static function cells(array $cells, int $from = 0): array
    {
        $values = array_map(fn (mixed $cell): string => trim((string) $cell), array_slice($cells, $from, count(self::COLUMNS)));

        return array_combine(self::COLUMNS, array_pad($values, count(self::COLUMNS), ''));
    }

    /**
     * The export of an agreement's projects, one row each, in the order of {@see COLUMNS}.
     *
     * @return list<list<string|float>>
     */
    public function rows(Contract $contract): array
    {
        $programs = GlProgram::query()->pluck('name_ar', 'id');
        $hasPrograms = Schema::hasColumn('gl_projects', 'program_id');

        return $contract->projects()->with('project')->orderBy('project_code')->get()
            ->map(fn (ContractProject $share): array => [
                $share->project_code, (string) $share->project?->name, (string) $share->project?->city,
                $hasPrograms && $share->project?->program_id !== null ? (string) ($programs[$share->project->program_id] ?? '') : '',
                (float) $share->amount,
            ])->all();
    }

    private function program(string $name): ?GlProgram
    {
        $name = mb_strtolower(trim($name));

        return GlProgram::query()->get()->first(fn (GlProgram $program): bool => in_array($name, [mb_strtolower(trim($program->name_ar)), mb_strtolower(trim($program->name_en)), (string) $program->id], true));
    }
}
