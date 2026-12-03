<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An employee on the staff register (`gl_staff`): the salary of their contract and the project whose payroll they are
 * on. `employee_id` is the same id as their payroll split (gl_payroll_splits.legacy_employee_id). A row linked to HC
 * HR (`hr_employee_id`) takes its name, position, salary, currency, dates and whether it is active from HR; only its
 * project is chosen here (App\Services\Payroll\HrStaff).
 *
 * @property int $id
 * @property int $employee_id
 * @property int|null $hr_employee_id
 * @property int|null $hr_contract_id
 * @property string $name
 * @property string|null $position
 * @property string $project_code
 * @property string $basic_pay
 * @property string $currency
 * @property \Illuminate\Support\Carbon|null $contract_starts_on
 * @property \Illuminate\Support\Carbon|null $contract_ends_on
 * @property string|null $pay_basis
 * @property bool $active
 * @property \Illuminate\Support\Carbon|null $hr_synced_at
 */
class StaffMember extends Model
{
    protected $table = 'gl_staff';

    protected $fillable = [
        'employee_id', 'hr_employee_id', 'hr_contract_id', 'name', 'position', 'project_code', 'basic_pay', 'currency',
        'contract_starts_on', 'contract_ends_on', 'pay_basis', 'active', 'hr_synced_at',
        'hr_program_id', 'hr_city_id', 'hr_center_id', 'project_source', 'project_options', 'project_review',
    ];

    /** How the project was chosen (2026-12-02): a link of HR's place, HC Tracking's agreements, or by hand. */
    public const SOURCE_LINK = 'link';

    public const SOURCE_TRACKING = 'tracking';

    /** Found in HC Hub (2026-12-03): the employee's projects there, or its agreements' places. */
    public const SOURCE_HUB = 'hub';

    public const SOURCE_MANUAL = 'manual';

    /** The ways a project was found by itself, so it follows HR (or the Hub) as they change. */
    public const FOLLOWS_HR = [self::SOURCE_LINK, self::SOURCE_TRACKING, self::SOURCE_HUB];

    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'hr_employee_id' => 'integer',
            'hr_contract_id' => 'integer',
            'hr_program_id' => 'integer',
            'hr_city_id' => 'integer',
            'hr_center_id' => 'integer',
            'project_options' => 'array',
            'project_review' => 'boolean',
            'basic_pay' => 'decimal:2',
            'contract_starts_on' => 'date',
            'contract_ends_on' => 'date',
            'active' => 'boolean',
            'hr_synced_at' => 'datetime',
        ];
    }

    /** Kept in step with HC HR: its HR fields are not changed here. */
    public function fromHr(): bool
    {
        return $this->hr_employee_id !== null;
    }

    /** The project follows HR's place by itself: none yet, or found by a link or by HC Tracking. */
    public function projectFollowsHr(): bool
    {
        return $this->project_code === '' || in_array($this->project_source, self::FOLLOWS_HR, true);
    }
}
