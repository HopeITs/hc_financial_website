<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The Financial Manager's decision on a budget exception of a pending voucher (finance decisions of 2026-11-16 and
 * 2026-12-16): a spend past what is left of a budget line (`overrun`), or a spend on an agreement's project that names
 * no budget line (`outside`). The voucher is approved only once every exception has its decision. An `outside` spend
 * either stays on the agreement (`keep`) or moves to CHC's own funds (`core`).
 *
 * @property int $id
 * @property string $voucher_id
 * @property string $kind
 * @property string|null $budget_line_key
 * @property string|null $project_code
 * @property string|null $account_code
 * @property string $amount the spend of this voucher: in the budget line's currency for an overrun, in USD for an outside spend
 * @property string $currency
 * @property string $decision
 * @property string $reason
 * @property int $decided_by
 * @property Carbon|null $created_at
 */
class VoucherBudgetDecision extends Model
{
    public const OVERRUN = 'overrun';

    public const OUTSIDE = 'outside';

    public const KEEP = 'keep';

    public const CORE = 'core';

    protected $table = 'gl_voucher_budget_decisions';

    protected $fillable = ['voucher_id', 'kind', 'budget_line_key', 'project_code', 'account_code', 'amount', 'currency', 'decision', 'reason', 'decided_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }

    /** The exception it answers: the budget line for an overrun, the project and account for an outside spend. */
    public function matchKey(): string
    {
        return $this->kind === self::OVERRUN ? 'overrun|'.$this->budget_line_key : 'outside|'.$this->project_code.'|'.$this->account_code;
    }
}
