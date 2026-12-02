<?php

namespace App\Services\Excel;

use App\Services\Excel\Datasets\AdvancesExcel;
use App\Services\Excel\Datasets\AgreementProjectsExcel;
use App\Services\Excel\Datasets\AssetCategoriesExcel;
use App\Services\Excel\Datasets\CashCountsExcel;
use App\Services\Excel\Datasets\ContractsExcel;
use App\Services\Excel\Datasets\DailyRatesExcel;
use App\Services\Excel\Datasets\DonorsExcel;
use App\Services\Excel\Datasets\FixedAssetsExcel;
use App\Services\Excel\Datasets\InstalmentsExcel;
use App\Services\Excel\Datasets\LoanScheduleExcel;
use App\Services\Excel\Datasets\MicroFilesExcel;
use App\Services\Excel\Datasets\MicroLoansExcel;
use App\Services\Excel\Datasets\MonthlyRatesExcel;
use App\Services\Excel\Datasets\PayrollLinesExcel;
use App\Services\Excel\Datasets\StaffExcel;
use App\Services\Excel\Datasets\WarehousesExcel;

/** The kinds of record the Excel tools handle, by the name a screen gives them. */
class ExcelKinds
{
    /** @var array<string, class-string<ExcelDataset>> */
    public const KINDS = [
        'daily_rates' => DailyRatesExcel::class,
        'monthly_rates' => MonthlyRatesExcel::class,
        'donors' => DonorsExcel::class,
        'agreements' => ContractsExcel::class,
        'agreement_projects' => AgreementProjectsExcel::class,
        'instalments' => InstalmentsExcel::class,
        'cash_counts' => CashCountsExcel::class,
        'advances' => AdvancesExcel::class,
        'micro_loans' => MicroLoansExcel::class,
        'loan_schedule' => LoanScheduleExcel::class,
        'micro_files' => MicroFilesExcel::class,
        'staff' => StaffExcel::class,
        'payroll_lines' => PayrollLinesExcel::class,
        'fixed_assets' => FixedAssetsExcel::class,
        'warehouses' => WarehousesExcel::class,
        'asset_kinds' => AssetCategoriesExcel::class,
    ];

    public function for(string $kind): ExcelDataset
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        return app(self::KINDS[$kind]);
    }
}
