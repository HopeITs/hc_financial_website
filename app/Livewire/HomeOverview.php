<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Models\User;
use App\Services\Home\HomeOverview as Overview;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The home page's overview (finance request of 2026-11-22): today's rates, the liquidity today and the donors'
 * instalments to follow, each only for the roles that see its screen. It loads by itself right after the page, like
 * the "Waiting for you" panel, so the project balances never wait for it.
 */
#[Defer]
class HomeOverview extends Component
{
    /** One panel of the desk (liquidity, rates or funding), or '' for all three (2026-12-01). */
    #[Locked]
    public string $panel = '';

    public function placeholder(): View
    {
        return view('components.home.overview-placeholder');
    }

    public function render(Overview $overview): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $today = CarbonImmutable::today();

        $wants = fn (string $part): bool => $this->panel === '' || $this->panel === $part;
        $showRates = $wants('rates') && $user->canOnScreen('alloc', ScreenAction::View);
        $showLiquidity = $wants('liquidity') && $user->canOnScreen('treasury', ScreenAction::View);
        $showFunding = $wants('funding') && $user->canOnScreen('contracts', ScreenAction::View);

        return view('livewire.home-overview', [
            'rates' => $showRates ? $overview->rates($today) : null,
            'pendingRates' => $showRates && $user->canOnScreen('alloc', ScreenAction::Approve) ? $overview->pendingRates() : 0,
            'liquidity' => $showLiquidity ? $overview->liquidity($today) : null,
            'funding' => $showFunding ? $overview->instalments($user, $today) : null,
        ]);
    }
}
