<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One budget line as it stood in a saved budget version.
 *
 * @property int $id
 * @property int $version_id
 * @property string $budget_line_key
 * @property string $project_code
 * @property string $name
 * @property string|null $category
 * @property string $account_code
 * @property string $amount
 * @property string $currency
 */
class BudgetVersionLine extends Model
{
    public $timestamps = false;

    protected $table = 'gl_budget_version_lines';

    protected $fillable = ['version_id', 'budget_line_key', 'project_code', 'name', 'category', 'account_code', 'amount', 'currency'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /** @return BelongsTo<BudgetVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(BudgetVersion::class, 'version_id');
    }
}
