<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A saved copy of an agreement's budget (finance decision of 2026-11-16): number 1 is the original, each later one a
 * revision with its reason and the donor's written approval. The Financial Manager approves each version; reports show
 * the original and the latest approved version side by side.
 *
 * @property int $id
 * @property int $contract_id
 * @property int $number
 * @property string|null $reason
 * @property string|null $approval_file_path
 * @property string|null $approval_file_name
 * @property int $created_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $created_at
 */
class BudgetVersion extends Model
{
    protected $table = 'gl_budget_versions';

    protected $fillable = ['contract_id', 'number', 'reason', 'approval_file_path', 'approval_file_name', 'created_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return HasMany<BudgetVersionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BudgetVersionLine::class, 'version_id');
    }

    public function isOriginal(): bool
    {
        return $this->number === 1;
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }
}
