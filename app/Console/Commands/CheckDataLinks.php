<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Models\StaffMember;
use App\Services\Contracts\TrackingAgreements;
use App\Services\Payroll\HrStaff;
use App\Support\DataLinks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tells IT, step by step, how the links with HC Hub (or HC HR and HC Tracking) stand and what to fix (finance report of
 * 2026-12-04: the register showed no salaries and no projects). It only reads; nothing is changed.
 */
class CheckDataLinks extends Command
{
    protected $signature = 'links:check';

    protected $description = 'Check the links with HC Hub (or HC HR and HC Tracking): source, salaries, agreements and projects';

    public function handle(HrStaff $hr, TrackingAgreements $tracking): int
    {
        $ok = true;
        $hub = DataLinks::usesHub();

        // 1. Where the data is read from.
        $this->components->twoColumnDetail('Data read from', $hub
            ? 'HC Hub ('.config('database.connections.hub.database').')'
            : 'HC HR ('.(config('database.connections.hr.database') ?: 'not set').') and HC Tracking ('.(config('database.connections.tracking.database') ?: 'not set').')');
        if (! $hub) {
            $this->components->warn('HUB_DB_DATABASE is empty in the configuration this site runs with, so the Hub is not used. Set the HUB_DB_* lines in .env, then run "php artisan config:clear" (and "php artisan config:cache" if the server caches its configuration).');
        }

        // 2. Employees and contracts.
        if (! $hr->isAvailable()) {
            $this->components->error('Employees cannot be read: '.$hr->problem());

            return self::FAILURE;
        }
        $this->components->twoColumnDetail('Employees with a contract', (string) count($hr->employees()));

        // 3. Salaries.
        $salaries = $hr->salaryCheck();
        $this->components->twoColumnDetail('Salaries', match ($salaries['status']) {
            'ok' => "read ({$salaries['read']} of {$salaries['tried']} tried)",
            'none' => 'no encrypted salary found to try',
            'no_key' => 'NOT READ: no key',
            'invalid_key' => 'NOT READ: the key is not valid',
            'wrong_key' => "NOT READ: the key opens none of {$salaries['tried']} salaries",
        });
        if (in_array($salaries['status'], ['no_key', 'invalid_key', 'wrong_key'], true)) {
            $ok = false;
            $this->components->warn('Set HR_SALARY_ENCRYPTION_KEY (or SALARY_ENCRYPTION_KEY) in this site\'s .env to the exact value of SALARY_ENCRYPTION_KEY in '.($hub ? 'the Hub\'s' : 'HR\'s').' .env, with its "base64:" at the start. If that line is missing or empty there, the salaries were encrypted with its APP_KEY: use that value. Then "php artisan config:clear" and "php artisan hr:sync-staff".');
        }

        // 4. Agreements: the projects of employees are found through the agreements linked here.
        $linked = Schema::hasColumn('gl_contracts', 'tracking_agreement_id') ? Contract::query()->whereNotNull('tracking_agreement_id')->count() : 0;
        $this->components->twoColumnDetail('Funding agreements readable', $tracking->isAvailable() ? 'yes' : 'NO');
        $this->components->twoColumnDetail('Agreements here linked to '.($hub ? 'the Hub' : 'Tracking'), (string) $linked);
        if ($linked === 0) {
            $ok = false;
            $this->components->warn('No agreement here is linked to '.($hub ? 'the Hub\'s' : 'Tracking\'s').' agreements, so no employee\'s project can be found by itself. In the program: Funding > Agreements > import from '.($hub ? 'the Hub' : 'Tracking').', or link each agreement to its counterpart; then "php artisan hr:sync-staff".');
        }

        // 5. Who works on which project, in the Hub.
        if ($hub) {
            try {
                $today = now()->toDateString();
                $members = DB::connection(DataLinks::HUB)->table('project_members')
                    ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
                $this->components->twoColumnDetail('Hub: current project memberships', (string) (clone $members)->count());
                $this->components->twoColumnDetail('Hub: employees on a project', (string) (clone $members)->distinct()->count('employee_id'));
                if ((clone $members)->count() === 0) {
                    $this->components->warn('The Hub says of nobody which project they work on (its project_members is empty): projects are found from the employees\' places and the agreements linked here only.');
                }
            } catch (Throwable $e) {
                $ok = false;
                $this->components->error('The Hub\'s project_members cannot be read: '.$e->getMessage());
            }
        }

        // 6. The register here.
        $active = StaffMember::query()->where('active', true);
        $this->components->twoColumnDetail('Register: active employees', (string) (clone $active)->count());
        $this->components->twoColumnDetail('Register: waiting for a project', (string) (clone $active)->where('project_code', '')->count());
        $this->components->twoColumnDetail('Register: project from the Hub / Tracking / place link', implode(' / ', array_map(
            fn (string $source): string => (string) (clone $active)->where('project_source', $source)->count(),
            [StaffMember::SOURCE_HUB, StaffMember::SOURCE_TRACKING, StaffMember::SOURCE_LINK],
        )));
        $this->components->twoColumnDetail('Last reading', (string) ($hr->lastSync()?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'never'));

        $ok ? $this->components->info('The links work.') : $this->components->warn('Fix the points above, then run "php artisan links:check" again.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
