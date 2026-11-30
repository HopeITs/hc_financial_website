<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\Ledger\BalancesOverview;
use App\Services\Projects\ProjectAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The balances page (finance request of 2026-11-30): the projects' balances, the micro-loan instalments owed to each
 * donor, the instalment funds, and the bank, cash and transfer accounts, on one day. Screen `rbalances`.
 */
#[Layout('components.layouts.app')]
class BalancesScreen extends Component
{
    public const TABS = ['projects', 'instalments', 'funds', 'cash'];

    #[Url]
    public string $tab = 'projects';

    #[Url]
    public string $date = '';

    public string $search = '';

    public function mount(): void
    {
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'projects';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) !== 1) {
            $this->date = CarbonImmutable::today()->toDateString();
        }
    }

    public function render(BalancesOverview $balances, ProjectAccess $access): View
    {
        Gate::authorize('screen', ['rbalances', 'view']);
        $user = Auth::user();
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) === 1 ? CarbonImmutable::parse($this->date) : CarbonImmutable::today();
        $amount = fn (?string $value): string => $value === null ? '—' : number_format((float) $value, 2);

        $projects = $this->tab === 'projects' ? $balances->projects($day, $user instanceof User ? $access->limitedTo($user) : []) : [];
        if ($this->search !== '') {
            $needle = mb_strtolower($this->search);
            $projects = array_values(array_filter($projects, fn (array $row): bool => str_contains(mb_strtolower($row['code'].' '.$row['name'].' '.$row['donor']), $needle)));
        }

        $cash = $this->tab === 'cash' ? $balances->cash($day) : null;
        $funds = $this->tab === 'funds' ? $balances->funds($day) : [];

        return view('livewire.balances', [
            'tabs' => array_map(fn (string $key): array => ['key' => $key, 'label' => __('balances.tab_'.$key)], self::TABS),
            'amount' => $amount,
            'projects' => $projects,
            'projectsTotal' => $amount((string) array_sum(array_map(fn (array $row): float => (float) $row['balance'], $projects))),
            'instalments' => $this->tab === 'instalments' ? $balances->instalmentsByDonor() : [],
            'funds' => $funds,
            'fundsTotal' => $amount((string) array_sum(array_map(fn (array $row): float => (float) ($row['value_usd'] ?? 0), $funds))),
            'cash' => $cash,
        ]);
    }
}
