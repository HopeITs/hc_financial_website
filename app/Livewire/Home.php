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
 * on a twelve column grid. Each change is kept at once.
 *
 * The panels are handled directly, like windows (finance feedback of 2026-12-02: no arranging mode): drag one by its
 * grip, minimise it to a tile, enlarge it to the full width and back, drag its corner to resize it, and a "⋯" menu for
 * the rest. One "Add" button opens a window with the panels, pages and ready layouts.
 */
#[Layout('components.layouts.app')]
class Home extends Component
{
    use DefersLoading;

    #[Url(as: 'city', except: '')]
    public string $city = '';

    /** Whether the "Add to my desk" window is open. */
    public bool $adding = false;

    public function openAdd(): void
    {
        $this->adding = true;
    }

    public function closeAdd(): void
    {
        $this->adding = false;
    }

    /** Gives a panel a size: a third, half, two thirds or the full width (its menu, or its corner dragged). */
    public function setSize(Desk $desk, string $panel, string $size): void
    {
        if (! in_array($size, Desk::SIZES, true)) {
            return;
        }

        $this->change($desk, __('home.desk.undo_resized', ['panel' => $this->title($panel)]), fn (array $layout): array => $this->each($layout, $panel, fn (array $entry): array => ['size' => $size] + $entry));
    }

    /** Enlarges a panel to the full width, or gives it back its usual size. */
    public function toggleWide(Desk $desk, string $panel): void
    {
        $usual = str_starts_with($panel, Desk::PAGE) ? Desk::PAGE_SIZE : (Desk::PANELS[$panel]['size'] ?? 'half');
        $current = collect($desk->layoutFor($this->user()))->firstWhere('panel', $panel)['size'] ?? $usual;

        $this->setSize($desk, $panel, $current === 'full' ? ($usual === 'full' ? 'half' : $usual) : 'full');
    }

    /**
     * The desk as it was before the last change, to undo it (phase 2, 2026-12-02): its layout (null for the role's
     * layout) and what the change was.
     *
     * @var array{layout: list<array<string, mixed>>|null, message: string}|null
     */
    public ?array $undo = null;

    /** Moves a panel one place earlier (-1) or later (1). */
    public function movePanel(Desk $desk, string $panel, int $step): void
    {
        $this->change($desk, __('home.desk.undo_moved', ['panel' => $this->title($panel)]), function (array $layout) use ($panel, $step): array {
            $index = array_search($panel, array_column($layout, 'panel'), true);
            $target = is_int($index) ? $index + ($step < 0 ? -1 : 1) : -1;

            if (is_int($index) && $target >= 0 && $target < count($layout)) {
                [$layout[$index], $layout[$target]] = [$layout[$target], $layout[$index]];
            }

            return $layout;
        });
    }

    /** A panel dragged to a new place on the desk (wire:sort): its key and its new position, from 0. */
    public function sortPanels(Desk $desk, string $item, int $position): void
    {
        $this->change($desk, __('home.desk.undo_moved', ['panel' => $this->title($item)]), function (array $layout) use ($item, $position): array {
            // The position counts the open panels only: the folded ones are tiles of their own, kept after them.
            $open = array_values(array_filter($layout, fn (array $entry): bool => ! $entry['folded']));
            $folded = array_values(array_filter($layout, fn (array $entry): bool => $entry['folded']));
            $index = array_search($item, array_column($open, 'panel'), true);
            if (! is_int($index)) {
                return $layout;
            }

            $entry = $open[$index];
            array_splice($open, $index, 1);
            array_splice($open, max(0, min($position, count($open))), 0, [$entry]);

            return [...$open, ...$folded];
        });
    }

    /** Pins a panel to the top of the desk, or lets it go back among the others. */
    public function togglePin(Desk $desk, string $panel): void
    {
        $this->change($desk, __('home.desk.undo_pinned', ['panel' => $this->title($panel)]), fn (array $layout): array => $this->each($layout, $panel, fn (array $entry): array => ['pinned' => ! $entry['pinned']] + $entry));
    }

    /** Folds a panel into a small tile at the end of the desk, or opens it again. */
    public function toggleFold(Desk $desk, string $panel): void
    {
        $this->change($desk, __('home.desk.undo_folded', ['panel' => $this->title($panel)]), fn (array $layout): array => $this->each($layout, $panel, fn (array $entry): array => ['folded' => ! $entry['folded']] + $entry));
    }

    public function removePanel(Desk $desk, string $panel): void
    {
        $this->change($desk, __('home.desk.undo_removed', ['panel' => $this->title($panel)]), fn (array $layout): array => array_values(array_filter($layout, fn (array $entry): bool => $entry['panel'] !== $panel)));
    }

    public function addPanel(Desk $desk, string $panel): void
    {
        if (! $desk->allows($this->user(), $panel)) {
            return;
        }

        $this->change($desk, __('home.desk.undo_added', ['panel' => $this->title($panel)]), fn (array $layout): array => in_array($panel, array_column($layout, 'panel'), true)
            ? $layout
            : [...$layout, $desk->entry($panel)]);
    }

    /** Puts a screen on the desk as a page card. */
    public function addPage(Desk $desk, string $screen): void
    {
        $this->addPanel($desk, Desk::PAGE.$screen);
    }

    /** A link of this site dragged onto the desk (from the top menu, say): its screen becomes a page card. */
    public function addPageFromUrl(Desk $desk, string $url): void
    {
        $screen = $desk->screenAt($url);

        if ($screen === null || ! $desk->allows($this->user(), Desk::PAGE.$screen)) {
            $this->dispatch('desk-drop-refused');

            return;
        }

        $this->addPage($desk, $screen);
    }

    /** Puts a ready layout on the desk; Undo brings back what was there. */
    public function applyLayout(Desk $desk, string $key): void
    {
        $ready = $desk->readyFor($this->user());
        if (! isset($ready[$key])) {
            return;
        }

        $this->change($desk, __('home.desk.undo_applied', ['layout' => __('home.desk.ready.'.$key)]), fn (): array => $ready[$key]);
    }

    /** Back to the role's layout. */
    public function resetDesk(Desk $desk): void
    {
        $this->change($desk, __('home.desk.undo_reset'), fn (): ?array => null);
    }

    /** Brings back the desk as it was before the last change. */
    public function undoChange(Desk $desk): void
    {
        if ($this->undo === null) {
            return;
        }

        $desk->save($this->user(), $this->undo['layout']);
        $this->undo = null;
    }

    public function forgetUndo(): void
    {
        $this->undo = null;
    }

    /**
     * Makes one change to the person's desk, keeping what was there for Undo.
     *
     * @param  callable(list<array<string, mixed>>): (list<array<string, mixed>>|null)  $change
     */
    private function change(Desk $desk, string $message, callable $change): void
    {
        $user = $this->user();
        $before = $desk->layoutFor($user);

        $this->undo = ['layout' => $desk->isDefault($user) ? null : $before, 'message' => $message];
        $desk->save($user, $change($before));
    }

    /**
     * The layout with one panel's entry changed.
     *
     * @param  list<array<string, mixed>>  $layout
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     * @return list<array<string, mixed>>
     */
    private function each(array $layout, string $panel, callable $change): array
    {
        return array_map(fn (array $entry): array => $entry['panel'] === $panel ? $change($entry) : $entry, $layout);
    }

    /** A panel's or a page card's name. */
    private function title(string $panel): string
    {
        return str_starts_with($panel, Desk::PAGE)
            ? __('navigation.screens.'.substr($panel, strlen(Desk::PAGE)))
            : __('home.desk.panels.'.$panel);
    }

    public function render(ActiveProjectBalances $balances, ProjectAccess $access, Desk $desk): View
    {
        $user = $this->user();
        $layout = $desk->layoutFor($user);
        $placed = array_column($layout, 'panel');
        $showMoney = in_array('projects', $placed, true);

        $shared = [
            'layout' => array_values(array_filter($layout, fn (array $entry): bool => ! $entry['folded'])),
            'folded' => array_values(array_filter($layout, fn (array $entry): bool => $entry['folded'])),
            'more' => array_values(array_diff($desk->available($user), $placed)),
            'morePages' => $this->adding ? $this->pageChoices($user, $placed) : [],
            'ready' => $this->adding ? array_keys($desk->readyFor($user)) : [],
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

    /**
     * The screens the person may still put on the desk as page cards, by menu group.
     *
     * @param  list<string>  $placed
     * @return array<string, list<string>> group => screen slugs
     */
    private function pageChoices(User $user, array $placed): array
    {
        $choices = [];

        foreach (Navigation::visibleGroups($user) as $group => $screens) {
            $left = array_values(array_filter($screens, fn (string $screen): bool => ! in_array(Desk::PAGE.$screen, $placed, true)));
            if ($left !== []) {
                $choices[$group] = $left;
            }
        }

        return $choices;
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
