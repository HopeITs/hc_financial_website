<?php

namespace App\Services\Payroll;

use App\Models\StaffMember;
use App\Support\DataLinks;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * The staff register kept in step with HC HR (finance request of 2026-12-02). HR's database is only read, through the
 * `hr` connection: each employee with a contract there is a row of the register here, with their name, the position,
 * salary and currency of their current contract, its dates, and whether they work now. A change in HR shows here at
 * the next reading: every fifteen minutes (`hr:sync-staff`), on opening the register, or on request.
 *
 * Only the project whose payroll an employee is on is chosen here, since HR does not know the finance projects; a new
 * employee waits on the register, without a project, until someone chooses it. An employee already on the register,
 * entered before the link, is found by their name and linked once. Salaries are encrypted in HR under its own key:
 * without that key (services.hr.salary_key) they stay as entered here, and so does a salary paid by the hour or the
 * session. An employee who leaves HR, or whose contract ends, stays on the register as inactive: their past payrolls
 * point at them.
 *
 * Once HC Hub is set up (finance request of 2026-12-03), the same tables are read from the Hub, which kept HR's ids, so
 * the register's links hold; an employee the Hub archives stops here too (App\Support\DataLinks).
 */
class HrStaff
{
    /** The old HR database's connection; App\Support\DataLinks::hr() says which one is read. */
    public const CONNECTION = DataLinks::HR;

    /** HR's currencies (App\Enums\Currency there). */
    private const CURRENCIES = [1 => 'SYP', 2 => 'USD', 3 => 'EUR'];

    /** What HR's contract salary is for (contracts.salary_per there). */
    private const PAY_BASIS = [1 => 'month', 2 => 'hour', 3 => 'session'];

    /** HR's draft contracts (ContractType::Draft there) are not contracts yet. */
    private const DRAFT = 4;

    /** The first payroll id given to an employee who comes from HR, far above the ids of the old payroll program. */
    private const FIRST_ID = 900000;

    private const LAST_SYNC = 'hr-staff-synced-at';

    private ?bool $reachable = null;

    private ?Encrypter $salaries = null;

    /** The projects of HR's places, found once per reading of HR. */
    private ?HrProjects $projects = null;

    private bool $salariesResolved = false;

    /** Why HR cannot be read, for IT (finance report of 2026-12-02): null while it can. */
    private ?string $problem = null;

    /** The link is set up and HR answers. */
    public function isAvailable(): bool
    {
        if ($this->reachable !== null) {
            return $this->reachable;
        }

        if ((string) config('database.connections.'.DataLinks::hr().'.database') === '') {
            $this->problem = DataLinks::hrSetting().' is empty in the configuration this site runs with. Check the .env, then run "php artisan config:clear" (and "php artisan config:cache" again if the server caches its configuration).';

            return $this->reachable = false;
        }

        if (! Schema::hasColumn('gl_staff', 'hr_employee_id')) {
            $this->problem = 'The column gl_staff.hr_employee_id is missing: run "php artisan migrate" (migration 2026_12_07_090000_add_hr_link_to_staff).';

            return $this->reachable = false;
        }

        foreach (['employees' => ['id', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'is_active', 'record_status'], 'contracts' => ['id', 'employee_id', 'position_id', 'type', 'start_date', 'end_date', 'terminated_at', 'is_active', 'salary', 'currency', 'salary_per'], 'positions' => ['id', 'title_en', 'title_ar', 'program_id', 'city_id', 'center_id']] as $table => $columns) {
            try {
                $this->db()->table($table)->limit(1)->get($columns);
            } catch (Throwable $e) {
                report($e);
                $connection = 'database.connections.'.DataLinks::hr();
                $table = config($connection.'.prefix').$table;
                $where = DataLinks::usesHub() ? 'in HC Hub' : '(HR_DB_PREFIX sets the tables\' prefix;';
                $this->problem = "HR's table \"{$table}\" cannot be read {$where} ".config($connection.'.username').'@'.config($connection.'.host').'/'.config($connection.'.database').(DataLinks::usesHub() ? ': ' : '): ').$e->getMessage();

                return $this->reachable = false;
            }
        }

        return $this->reachable = true;
    }

    /** Why HR cannot be read, in a sentence for IT, or null when it can. */
    public function problem(): ?string
    {
        return $this->isAvailable() ? null : $this->problem;
    }

    /** HR's salaries can be read here. */
    public function readsSalaries(): bool
    {
        return $this->salaryEncrypter() !== null;
    }

    /**
     * Whether HR's salaries can be read, tried on a sample of them (finance report of 2026-12-04): no key, a key that is
     * not a valid key, a key that opens none of them (not the one they were encrypted with), or fine.
     *
     * @return array{status: 'no_key'|'invalid_key'|'wrong_key'|'ok'|'none', tried: int, read: int}
     */
    public function salaryCheck(int $sample = 20): array
    {
        $key = trim((string) config('services.hr.salary_key'));
        if ($key === '') {
            return ['status' => 'no_key', 'tried' => 0, 'read' => 0];
        }

        if ($this->salaryEncrypter() === null) {
            return ['status' => 'invalid_key', 'tried' => 0, 'read' => 0];
        }

        $stored = $this->isAvailable()
            ? $this->db()->table('contracts')->whereNotNull('salary')->where('salary', '!=', '')->orderByDesc('id')->limit($sample)->pluck('salary')
                ->reject(fn ($salary): bool => is_numeric($salary))->values()
            : collect();
        $read = $stored->filter(fn ($salary): bool => $this->salary($salary) !== null)->count();

        return ['status' => $stored->isEmpty() ? 'none' : ($read === 0 ? 'wrong_key' : 'ok'), 'tried' => $stored->count(), 'read' => $read];
    }

    public function lastSync(): ?CarbonImmutable
    {
        $at = Cache::get(self::LAST_SYNC);

        return is_string($at) ? CarbonImmutable::parse($at) : null;
    }

    /** Reads HR again when the last reading is older than $minutes (on opening the register). */
    public function syncIfStale(int $minutes = 10): ?array
    {
        $last = $this->lastSync();

        return $last === null || $last->lt(now()->subMinutes($minutes)) ? $this->sync() : null;
    }

    /**
     * Brings the register in step with HR.
     *
     * @return array{added: int, updated: int, linked: int, stopped: int, no_project: int, salary_kept: int}|null null when HR cannot be read
     */
    public function sync(): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $now = now();
        $this->projects = null;
        $summary = ['added' => 0, 'updated' => 0, 'linked' => 0, 'stopped' => 0, 'no_project' => 0, 'salary_kept' => 0];
        $seen = [];

        foreach ($this->employees() as $employee) {
            $seen[] = $employee['hr_employee_id'];
            $member = StaffMember::query()->where('hr_employee_id', $employee['hr_employee_id'])->first() ?? $this->sameName($employee);
            $values = [
                'hr_employee_id' => $employee['hr_employee_id'], 'hr_contract_id' => $employee['hr_contract_id'],
                'name' => $employee['name'], 'position' => $employee['position'], 'currency' => $employee['currency'],
                'contract_starts_on' => $employee['starts_on'], 'contract_ends_on' => $employee['ends_on'],
                'pay_basis' => $employee['pay_basis'], 'active' => $employee['active'], 'hr_synced_at' => $now,
            ];

            // Only a monthly salary is a payroll's basic pay; an hourly one, or one that cannot be read, stays as it is.
            if ($employee['salary'] !== null && $employee['pay_basis'] === 'month') {
                $values['basic_pay'] = $employee['salary'];
            } else {
                $summary['salary_kept']++;
            }

            $values += $this->project($member, $employee);

            if ($member === null) {
                StaffMember::query()->create($values + [
                    'employee_id' => $this->nextId(), 'project_code' => '', 'basic_pay' => $values['basic_pay'] ?? '0',
                ]);
                $summary['added']++;

                continue;
            }

            if ($member->hr_employee_id === null) {
                $summary['linked']++;
            }

            $member->fill($values);
            if ($member->isDirty(array_keys(array_diff_key($values, ['hr_synced_at' => true])))) {
                $summary['updated']++;
            }
            $member->save();
        }

        // Gone from HR, or without a contract there any more: kept, but no longer on a payroll.
        $summary['stopped'] = StaffMember::query()->whereNotNull('hr_employee_id')->whereNotIn('hr_employee_id', $seen ?: [0])->where('active', true)
            ->update(['active' => false, 'hr_synced_at' => $now]);

        $summary['no_project'] = StaffMember::query()->where('active', true)->where('project_code', '')->count();
        Cache::forever(self::LAST_SYNC, $now->toIso8601String());

        return $summary;
    }

    /**
     * Every employee of HR with a contract (drafts aside), on their current contract: the one running today, or else
     * the latest one.
     *
     * @return list<array{hr_employee_id: int, hr_contract_id: int, name: string, names: list<string>, position: string|null, salary: string|null, currency: string, pay_basis: string|null, starts_on: string|null, ends_on: string|null, active: bool}>
     */
    public function employees(): array
    {
        $today = now()->toDateString();
        $contracts = $this->db()->table('contracts')
            ->leftJoin('positions', 'positions.id', '=', 'contracts.position_id')
            ->where(fn ($query) => $query->whereNull('contracts.type')->orWhere('contracts.type', '!=', self::DRAFT))
            ->orderByDesc('contracts.start_date')->orderByDesc('contracts.id')
            ->get([
                'contracts.id', 'contracts.employee_id', 'contracts.start_date', 'contracts.end_date', 'contracts.terminated_at',
                'contracts.is_active', 'contracts.salary', 'contracts.currency', 'contracts.salary_per', 'positions.title_en', 'positions.title_ar',
                'positions.program_id', 'positions.city_id', 'positions.center_id',
            ])
            ->groupBy('employee_id');

        // HC Hub archives an employee who leaves instead of deleting them: archived is not working.
        $archives = DataLinks::usesHub() && $this->db()->getSchemaBuilder()->hasColumn('employees', 'archived_at');
        $employees = $this->db()->table('employees')->whereIn('id', $contracts->keys()->all())
            ->get(['id', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'is_active', 'record_status', ...($archives ? ['archived_at'] : [])]);

        $arabic = app()->getLocale() === 'ar';
        $rows = [];

        foreach ($employees as $employee) {
            $theirs = $contracts->get($employee->id);
            $running = $theirs->first(fn (object $contract): bool => $this->runs($contract, $today));
            $contract = $running ?? $theirs->first();
            $nameAr = trim($employee->first_name_ar.' '.$employee->last_name_ar);
            $nameEn = trim($employee->first_name_en.' '.$employee->last_name_en);

            $rows[] = [
                'hr_employee_id' => (int) $employee->id,
                'hr_contract_id' => (int) $contract->id,
                'name' => $nameAr !== '' ? $nameAr : $nameEn,
                'names' => array_values(array_filter([$nameAr, $nameEn])),
                'position' => ($arabic ? ($contract->title_ar ?: $contract->title_en) : ($contract->title_en ?: $contract->title_ar)) ?: null,
                'salary' => $this->salary($contract->salary),
                'currency' => self::CURRENCIES[(int) $contract->currency] ?? 'USD',
                'pay_basis' => self::PAY_BASIS[(int) $contract->salary_per] ?? null,
                'starts_on' => $contract->start_date ? substr((string) $contract->start_date, 0, 10) : null,
                'ends_on' => $contract->end_date ? substr((string) $contract->end_date, 0, 10) : null,
                'active' => (bool) $employee->is_active && ($employee->record_status ?? 'complete') !== 'draft' && $running !== null && ($employee->archived_at ?? null) === null,
                'program_id' => $contract->program_id !== null ? (int) $contract->program_id : null,
                'city_id' => $contract->city_id !== null ? (int) $contract->city_id : null,
                'center_id' => $contract->center_id !== null ? (int) $contract->center_id : null,
            ];
        }

        return $rows;
    }

    /**
     * Where the employee is in HR, and the project that follows from it (finance request of 2026-12-02): taken by
     * itself when one project is found and the project was not chosen by hand; otherwise offered. A project chosen by
     * hand stays, and is marked for a look when HR moves the employee to a place that has other projects.
     *
     * @param  array{hr_employee_id: int, program_id: int|null, city_id: int|null, center_id: int|null}  $employee
     * @return array<string, mixed>
     */
    private function project(?StaffMember $member, array $employee): array
    {
        if (! Schema::hasColumn('gl_staff', 'hr_program_id')) {
            return [];
        }

        $place = ['hr_program_id' => $employee['program_id'], 'hr_city_id' => $employee['city_id'], 'hr_center_id' => $employee['center_id']];
        $this->projects ??= app(HrProjects::class);
        $found = $this->projects->resolve($employee['program_id'], $employee['city_id'], $employee['center_id'], $employee['hr_employee_id']);
        $moved = $member !== null && [$member->hr_program_id, $member->hr_city_id, $member->hr_center_id] !== array_values($place);
        $values = $place + ['project_options' => count($found['codes']) > 1 ? $found['codes'] : null];

        if ($member === null || $member->projectFollowsHr()) {
            if (count($found['codes']) === 1) {
                return $values + ['project_code' => $found['codes'][0], 'project_source' => $found['via'], 'project_review' => false];
            }

            // Moved, or never placed: the project found before no longer holds.
            return $member !== null && ($moved || $member->project_code === '') ? $values + ['project_code' => '', 'project_source' => null] : $values;
        }

        if ($moved && $member->hr_program_id !== null && $found['codes'] !== [] && ! in_array($member->project_code, $found['codes'], true)) {
            $values['project_review'] = true;
            $values['project_options'] = $found['codes'];
        }

        return $values;
    }

    /**
     * The names of HR's programs, cities and centers, for the links of places to projects.
     *
     * @return array{programs: array<int, string>, cities: array<int, string>, centers: array<int, string>}
     */
    public function placeNames(): array
    {
        $arabic = app()->getLocale() === 'ar';
        $named = fn (string $table) => $this->db()->table($table)->get(['id', 'name_en', 'name_ar'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => (string) ($arabic ? ($row->name_ar ?: $row->name_en) : ($row->name_en ?: $row->name_ar))])->all();

        try {
            return [
                'programs' => $this->db()->table('programs')->pluck('name', 'id')->map(fn ($name): string => trim((string) $name))->all(),
                'cities' => $named('cities'),
                'centers' => $named('centers'),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['programs' => [], 'cities' => [], 'centers' => []];
        }
    }

    private function runs(object $contract, string $today): bool
    {
        return (bool) $contract->is_active
            && $contract->terminated_at === null
            && $contract->start_date !== null && substr((string) $contract->start_date, 0, 10) <= $today
            && ($contract->end_date === null || substr((string) $contract->end_date, 0, 10) >= $today);
    }

    /**
     * An employee entered here before the link, found by their name in Arabic or English when exactly one unlinked
     * row has it.
     *
     * @param  array{names: list<string>}  $employee
     */
    private function sameName(array $employee): ?StaffMember
    {
        $names = array_map(fn (string $name): string => $this->plain($name), $employee['names']);
        $found = StaffMember::query()->whereNull('hr_employee_id')->get()
            ->filter(fn (StaffMember $member): bool => in_array($this->plain($member->name), $names, true));

        return $found->count() === 1 ? $found->first() : null;
    }

    private function plain(string $name): string
    {
        $name = str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $name);

        return Str::of($name)->lower()->squish()->toString();
    }

    private function nextId(): int
    {
        return max(self::FIRST_ID, (int) StaffMember::query()->max('employee_id') + 1);
    }

    /** HR's salary in plain figures, or null when it is empty or cannot be read here. */
    private function salary(mixed $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        if (is_numeric($stored)) {
            return number_format((float) $stored, 2, '.', '');
        }

        $encrypter = $this->salaryEncrypter();
        if ($encrypter === null) {
            return null;
        }

        try {
            $plain = $encrypter->decryptString((string) $stored);
        } catch (DecryptException) {
            return null;
        }

        return is_numeric($plain) ? number_format((float) $plain, 2, '.', '') : null;
    }

    private function salaryEncrypter(): ?Encrypter
    {
        if ($this->salariesResolved) {
            return $this->salaries;
        }

        $this->salariesResolved = true;
        $key = (string) config('services.hr.salary_key');
        $key = Str::startsWith($key, 'base64:') ? (string) base64_decode(Str::after($key, 'base64:'), true) : $key;
        $cipher = (string) config('services.hr.salary_cipher', 'AES-256-CBC');

        return $this->salaries = $key !== '' && Encrypter::supported($key, $cipher) ? new Encrypter($key, $cipher) : null;
    }

    private function db(): Connection
    {
        return DB::connection(DataLinks::hr());
    }
}
