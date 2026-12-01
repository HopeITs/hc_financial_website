<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Models\Contract;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Contracts\TrackingAgreements;
use App\Services\Home\HomeOverview as Overview;
use App\Services\Home\WaitingWork;
use App\Services\Projects\ProjectAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The desk's own panels (finance request of 2026-12-01), each loading by itself after the page:
 *
 *  - `headline`: the one sentence under the greeting that says what needs the person today;
 *  - `recent`: the vouchers they prepared lately and where each stands;
 *  - `tracking`: the transfers HC Tracking follows for the agreements linked to it, still to arrive.
 */
#[Defer]
class HomePanels extends Component
{
    /** The most rows a list panel shows. */
    public const ROWS = 8;

    #[Locked]
    public string $panel = 'headline';

    public function placeholder(): View
    {
        return view('components.home.panel-placeholder', ['panel' => $this->panel]);
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return match ($this->panel) {
            'recent' => view('livewire.home-panels.recent', ['vouchers' => $this->recent($user)]),
            'tracking' => $this->tracking($user),
            default => view('livewire.home-panels.headline', ['parts' => $this->headline($user)]),
        };
    }

    /**
     * What needs the person today, in a few short parts: their waiting work, late instalments and missing rates.
     *
     * @return list<string>
     */
    private function headline(User $user): array
    {
        $parts = [];
        $waiting = collect(app(WaitingWork::class)->for($user))->sum('count');
        if ($waiting > 0) {
            $parts[] = trans_choice('home.desk.needs_waiting', $waiting, ['count' => $waiting]);
        }

        $today = CarbonImmutable::today();
        $overview = app(Overview::class);

        if ($user->canOnScreen('contracts', ScreenAction::View)) {
            $late = $overview->instalments($user, $today)['late_count'];
            if ($late > 0) {
                $parts[] = trans_choice('home.desk.needs_late', $late, ['count' => $late]);
            }
        }

        if ($user->canOnScreen('alloc', ScreenAction::View)) {
            $missing = collect($overview->rates($today))->whereNull('rate')->pluck('currency')->all();
            if ($missing !== []) {
                $parts[] = __('home.desk.needs_rates', ['currencies' => implode('، ', $missing)]);
            }
        }

        return $parts;
    }

    /** @return list<Voucher> */
    private function recent(User $user): array
    {
        if (! $user->canOnScreen('vouchers', ScreenAction::View)) {
            return [];
        }

        return Voucher::query()
            ->where('prepared_by', (int) $user->getAuthIdentifier())
            ->orderByDesc('created_at')
            ->limit(self::ROWS)
            ->get()
            ->all();
    }

    private function tracking(User $user): View
    {
        $tracking = app(TrackingAgreements::class);
        $available = $user->canOnScreen('contracts', ScreenAction::View) && $tracking->isAvailable();
        $rows = [];

        if ($available) {
            $contracts = Contract::query()
                ->visibleTo(app(ProjectAccess::class)->limitedTo($user))
                ->whereNotNull('tracking_agreement_id')
                ->get();

            foreach ($contracts as $contract) {
                foreach ($tracking->transfers($contract) as $transfer) {
                    if ($transfer['received'] === null) {
                        $rows[] = $transfer + ['contract_id' => $contract->id, 'number' => $contract->number, 'title' => $contract->title];
                    }
                }
            }

            usort($rows, fn (array $a, array $b): int => strcmp((string) $a['scheduled'], (string) $b['scheduled']));
        }

        return view('livewire.home-panels.tracking', [
            'available' => $available,
            'rows' => array_slice($rows, 0, self::ROWS),
            'today' => CarbonImmutable::today()->toDateString(),
        ]);
    }
}
