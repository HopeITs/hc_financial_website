<?php

namespace App\Livewire;

use App\Data\ProjectCash;
use App\Livewire\Concerns\DefersLoading;
use App\Models\User;
use App\Services\Home\Desk;
use App\Services\Projects\ActiveProjectBalances;
use App\Services\Projects\ProjectAccess;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The landing page as a desk (finance request of 2026-12-01, in the manner of HC Tracking): the day and a greeting, one
 * sentence on what needs the person today, their quick actions, then the panels they arranged (or their role's default)
 * on a twelve column grid. "Customize" moves, resizes, removes and adds panels; each change is kept at once.
 */
#[Layout('components.layouts.app')]
class Home extends Component
{
    use DefersLoading;

    #[Url(as: 'city', except: '')]
    public string $city = '';

    /** Whether the panels show their arranging tools. */
    public bool $customizing = false;

    public function customize(): void
    {
        $this->customizing = ! $this->customizing;
    }

    /** Moves a panel one place earlier (-1) or later (1). */
    public function movePanel(Desk $desk, string $panel, int $step): void
    {
        $layout = $desk->layoutFor($this->user());
        $index = array_search($panel, array_column($layout, 'panel'), true);
        $target = is_int($index) ? $index + ($step < 0 ? -1 : 1) : -1;

        if (! is_int($index) || $target < 0 || $target >= count($layout)) {
            return;
        }

        [$layout[$index], $layout[$target]] = [$layout[$target], $layout[$index]];
        $desk->save($this->user(), $layout);
    }

    /** Gives a panel the next size: a third, half, two thirds, the whole width, then a third again. */
    public function resizePanel(Desk $desk, string $panel): void
    {
        $layout = $desk->layoutFor($this->user());

        foreach ($layout as $i => $entry) {
            if ($entry['panel'] === $panel) {
                $at = array_search($entry['size'], Desk::SIZES, true);
                $layout[$i]['size'] = Desk::SIZES[((is_int($at) ? $at : 0) + 1) % count(Desk::SIZES)];
            }
        }

        $desk->save($this->user(), $layout);
    }

    public function removePanel(Desk $desk, string $panel): void
    {
        $layout = array_values(array_filter($desk->layoutFor($this->user()), fn (array $entry): bool => $entry['panel'] !== $panel));
        $desk->save($this->user(), $layout);
    }

    public function addPanel(Desk $desk, string $panel): void
    {
        if (! $desk->allows($this->user(), $panel)) {
            return;
        }

        $layout = $desk->layoutFor($this->user());
        if (! in_array($panel, array_column($layout, 'panel'), true)) {
            $layout[] = ['panel' => $panel, 'size' => Desk::PANELS[$panel]['size']];
        }

        $desk->save($this->user(), $layout);
    }

    /** Back to the role's layout. */
    public function resetDesk(Desk $desk): void
    {
        $desk->save($this->user(), null);
    }

    public function render(ActiveProjectBalances $balances, ProjectAccess $access, Desk $desk): View
    {
        $user = $this->user();
        $layout = $desk->layoutFor($user);
        $placed = array_column($layout, 'panel');
        $showMoney = in_array('projects', $placed, true);

        $shared = [
            'layout' => $layout,
            'more' => array_values(array_diff($desk->available($user), $placed)),
            'canSave' => $desk->canSave(),
            'greeting' => $this->greeting(),
            'today' => CarbonImmutable::now()->translatedFormat('l j F Y'),
            'actions' => $this->quickActions(),
            'showMoney' => $showMoney,
        ];

        // The projects' balances are read only when their panel is on the desk (finance decision of 2026-11-25: only
        // for those who see the projects' money).
        if (! $showMoney) {
            return view('livewire.home', $shared + ['projects' => collect(), 'cities' => collect(), 'stats' => []]);
        }

        $limit = $access->limitedTo($user);
        $scope = md5((string) json_encode($limit));
        $cities = collect(Cache::remember('home.cities.'.$scope, self::CACHE_SECONDS, fn (): array => $balances->cities($limit)->all()));

        // A city that has no active project is not a filter; an unknown one shows everything.
        $city = $this->city !== '' && $cities->has($this->city) ? $this->city : null;

        $projects = $this->activeProjects($balances, $city, $limit, $scope);

        return view('livewire.home', $shared + [
            'projects' => $projects,
            'cities' => $cities,
            'stats' => [
                'projects' => number_format($projects->count()),
                'cities' => number_format($projects->pluck('city')->filter()->unique()->count()),
                'usd' => number_format((float) $projects->sum(fn (ProjectCash $project): float => (float) $project->usd), 2),
                'syp' => number_format((float) $projects->sum(fn (ProjectCash $project): float => (float) $project->syp), 2),
            ],
        ]);
    }

    /** Good morning or good evening, with the person's name. */
    private function greeting(): string
    {
        $hour = (int) CarbonImmutable::now()->format('G');

        return __($hour < 12 ? 'home.desk.morning' : 'home.desk.evening', ['name' => (string) $this->user()->name]);
    }

    /**
     * The active projects' cash, kept for a minute: the page asks again at every click (finance request of
     * 2026-11-24). The cache holds plain arrays only, as the cache store unserializes no classes.
     *
     * @param  list<string>|null  $limit
     * @return Collection<int, ProjectCash>
     */
    private function activeProjects(ActiveProjectBalances $balances, ?string $city, ?array $limit, string $scope): Collection
    {
        $rows = Cache::remember(
            'home.projects.'.$scope.'.'.md5($city ?? ''),
            self::CACHE_SECONDS,
            fn (): array => $balances->activeProjects($city, $limit)->map(fn (ProjectCash $balance): array => get_object_vars($balance))->all(),
        );

        return collect($rows)->map(fn (array $row): ProjectCash => new ProjectCash(...$row))->values();
    }

    /** How long the balances stay before they are read again, in seconds. */
    private const CACHE_SECONDS = 60;

    /**
     * The everyday entries the person may make, as buttons (finance request of 2026-11-22).
     *
     * @return list<array{slug: string, icon: string, url: string}>
     */
    private function quickActions(): array
    {
        return Navigation::creatable($this->user(), self::QUICK_ACTIONS);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** The quick actions, screen slug => icon, in the order they show. */
    private const QUICK_ACTIONS = [
        'receipt' => 'arrow-down-tray',
        'single' => 'arrow-up-tray',
        'purchases' => 'shopping-cart',
        'advance' => 'hand-raised',
        'transfers' => 'arrows-right-left',
        'payments' => 'banknotes',
        'journal' => 'book-open',
        'tills' => 'calculator',
    ];
}
