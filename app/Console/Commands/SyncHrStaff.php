<?php

namespace App\Console\Commands;

use App\Services\Payroll\HrStaff;
use Illuminate\Console\Command;

/**
 * Brings the staff register in step with HC HR (finance request of 2026-12-02). Scheduled every fifteen minutes in
 * routes/console.php; does nothing while the link is not set up.
 */
class SyncHrStaff extends Command
{
    protected $signature = 'hr:sync-staff';

    protected $description = 'Bring the staff register in step with the employees and contracts of HC HR';

    public function handle(HrStaff $hr): int
    {
        $result = $hr->sync();

        if ($result === null) {
            $this->components->warn('HC HR cannot be read: set HR_DB_DATABASE and the other HR_DB_* values, and run the migrations.');

            return self::SUCCESS;
        }

        $this->components->info("HC HR: {$result['added']} added, {$result['updated']} updated, {$result['linked']} linked, {$result['stopped']} stopped, {$result['no_project']} without a project.");

        if (! $hr->readsSalaries()) {
            $this->components->warn('HR salaries are not read: set HR_SALARY_ENCRYPTION_KEY to HR\'s salary key.');
        }

        return self::SUCCESS;
    }
}
