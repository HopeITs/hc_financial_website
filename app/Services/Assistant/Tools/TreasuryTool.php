<?php

namespace App\Services\Assistant\Tools;

use App\Models\User;
use App\Services\Treasury\CashBook;
use Carbon\CarbonImmutable;

/**
 * Where the money is, as the liquidity position shows it (CashBook, the one source of the cash balances since the
 * finance clean-up of 2026-12-18, so the assistant and the screens give the same figures).
 */
class TreasuryTool extends Tool
{
    public function __construct(private readonly CashBook $book) {}

    public function name(): string
    {
        return 'treasury_position';
    }

    public function allows(User $user): bool
    {
        return $this->can($user, 'treasury');
    }

    public function definition(): array
    {
        return [
            'description' => 'The liquidity position at the end of a day or today, as the liquidity screen shows it: the banks, the transfer company and each city\'s safes and tills, each cash account with its balance in its own currency (orig), in book dollars (usd), at today\'s value in dollars (value; null when the currency has no rate) and the part still pending approval (pending); each group\'s value, the totals in book dollars and at today\'s value, and the currencies missing a rate.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'as_at' => ['type' => 'string', 'description' => 'Day YYYY-MM-DD; leave empty for now.'],
                ],
            ],
        ];
    }

    public function run(User $user, array $input, string $conversationId): array
    {
        $day = $this->day($input, 'as_at');

        return $this->book->position($day !== null ? CarbonImmutable::parse($day) : CarbonImmutable::today()) + [
            'basis' => 'approved and pending vouchers, the pending part shown apart',
        ];
    }
}
