<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * A ledger project: the unit that owns money. `legacy_account_id` points at the Windows program's `account.ID`.
 *
 * @property string $code
 * @property string $name
 * @property string|null $contract_number
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property string|null $donor
 * @property string $restriction
 * @property string|null $city
 * @property string $donor_currency
 * @property string $donor_rate
 * @property int|null $legacy_account_id
 * @property bool $is_general_account
 * @property int|null $program_id the program it belongs to (finance request of 2026-11-30)
 * @property Carbon|null $stopped_at when it was stopped: out of the lists, kept in the reports (2026-12-03)
 * @property int|null $stopped_by
 */
class GlProject extends Model
{
    protected $table = 'gl_projects';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code', 'name', 'contract_number', 'start_date', 'end_date', 'donor', 'restriction', 'city', 'donor_currency', 'donor_rate',
        'legacy_account_id', 'is_general_account', 'program_id', 'stopped_at', 'stopped_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'stopped_at' => 'datetime',
            'donor_rate' => 'decimal:6',
            'legacy_account_id' => 'integer',
            'is_general_account' => 'boolean',
        ];
    }

    /** @return HasMany<GlBudgetLine, $this> */
    public function budgetLines(): HasMany
    {
        return $this->hasMany(GlBudgetLine::class, 'project_code', 'code');
    }

    /** Whether the stopped projects can be told apart (the migration has run). */
    public static function canStop(): bool
    {
        return Schema::hasColumn('gl_projects', 'stopped_at');
    }

    /**
     * The projects still in use, for every list a person chooses a project from (finance request of 2026-12-03): a
     * stopped project leaves them, while its past entries stay in the reports.
     *
     * @param  Builder<GlProject>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        if (self::canStop()) {
            $query->whereNull($query->qualifyColumn('stopped_at'));
        }
    }

    public function isStopped(): bool
    {
        return self::canStop() && $this->getAttribute('stopped_at') !== null;
    }
}
