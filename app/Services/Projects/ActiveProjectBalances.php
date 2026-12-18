<?php

namespace App\Services\Projects;

use App\Data\ProjectCash;
use App\Models\GlProject;
use App\Services\Ledger\ProjectBalances;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The cash each active project holds, for the home page, read from the ledger's approved vouchers (finance decision
 * of 2026-11-27, leaving the Windows program: its `cash_balances` view stops moving once it is switched off).
 *
 * A project is active while it has not ended, and stays on the list after its end date while it still holds cash. The
 * pounds and the dollars are each the cash lines of that currency as entered; euros are shown in dollars beside them.
 */
class ActiveProjectBalances
{
    public function __construct(private readonly ProjectBalances $balances) {}

    /**
     * The active projects with their cash, by name; only one city's when given.
     *
     * @param  list<string>|null  $limitedTo  the codes the person may see, or null for all
     * @return Collection<int, ProjectCash>
     */
    public function activeProjects(?string $city = null, ?array $limitedTo = null): Collection
    {
        $cash = $this->cash();
        $today = CarbonImmutable::today()->toDateString();

        return GlProject::query()->inUse()->where('is_general_account', false)
            ->when($limitedTo !== null, fn ($query) => $query->whereIn('code', $limitedTo ?? []))
            ->when($city !== null, fn ($query) => $query->where('city', $city))
            ->orderBy('name')
            ->get(['code', 'name', 'city', 'end_date'])
            ->map(function (GlProject $project) use ($cash, $today): ?ProjectCash {
                $held = $cash[$project->code] ?? [];
                $balance = new ProjectCash(
                    code: $project->code,
                    name: (string) $project->name,
                    city: $project->city !== null && $project->city !== '' ? (string) $project->city : null,
                    syp: $held['SYP'] ?? '0.00',
                    usd: $held['USD'] ?? '0.00',
                    otherUsd: $held['other_usd'] ?? '0.00',
                );
                $ended = $project->end_date !== null && $project->end_date->toDateString() < $today;

                return ! $ended || $balance->holdsCash() ? $balance : null;
            })
            ->filter()
            ->values();
    }

    /**
     * The cities that have at least one active project, for the filter: city => city.
     *
     * @param  list<string>|null  $limitedTo
     * @return Collection<string, string>
     */
    public function cities(?array $limitedTo = null): Collection
    {
        return $this->activeProjects(null, $limitedTo)->pluck('city')->filter()->unique()->sort()
            ->mapWithKeys(fn (string $city): array => [$city => $city]);
    }

    /**
     * The cash of every project from the approved vouchers (ProjectBalances::totals, the one source of the project
     * balances): project => SYP and USD as entered, any other currency in dollars.
     *
     * @return array<string, array<string, string>>
     */
    private function cash(): array
    {
        $cash = [];
        foreach ($this->balances->totals() as $code => $totals) {
            foreach ($totals['cash'] as $currency => $amount) {
                if (in_array($currency, ['SYP', 'USD'], true)) {
                    $cash[(string) $code][$currency] = $amount;
                } else {
                    $cash[(string) $code]['other_usd'] = bcadd($cash[(string) $code]['other_usd'] ?? '0.00', $totals['cash_usd'][$currency], 2);
                }
            }
        }

        return $cash;
    }
}
