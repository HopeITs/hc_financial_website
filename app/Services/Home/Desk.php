<?php

namespace App\Services\Home;

use App\Enums\ScreenAction;
use App\Models\User;
use App\Models\WebUserProfile;
use App\Services\Projects\ProjectAccess;
use App\Support\Navigation;
use Illuminate\Support\Facades\Schema;

/**
 * The home page as a desk (finance request of 2026-12-01, in the manner of HC Tracking's Desk): panels on a twelve
 * column grid, each person's own arrangement kept on their profile (`web_user_profiles.desk_layout`). Someone who never
 * arranged theirs gets the default layout, cut to the panels their role may see, so each role starts with what fits it.
 *
 * Phase 2 (2026-12-02): a panel can be pinned to the top or folded into a small tile; any screen the person may open
 * can sit on the desk as a page card (`page:<slug>`); and ready layouts put a whole arrangement on at once.
 *
 * @phpstan-type Entry array{panel: string, size: string, pinned: bool, folded: bool}
 */
class Desk
{
    /** The panels, in their default order, with the icon and default size of each. */
    public const PANELS = [
        'waiting' => ['icon' => 'inbox-stack', 'size' => 'full'],
        'liquidity' => ['icon' => 'banknotes', 'size' => 'two_thirds'],
        'rates' => ['icon' => 'currency-dollar', 'size' => 'third'],
        'funding' => ['icon' => 'calendar-days', 'size' => 'full'],
        'projects' => ['icon' => 'folder', 'size' => 'full'],
        'recent' => ['icon' => 'document-text', 'size' => 'half'],
        'tracking' => ['icon' => 'arrows-right-left', 'size' => 'half'],
    ];

    /** The sizes a panel takes, smallest first: a third, half, two thirds or the whole width of the desk. */
    public const SIZES = ['third', 'half', 'two_thirds', 'full'];

    /** A page card starts as a third of the desk. */
    public const PAGE_SIZE = 'third';

    /** The prefix of a page card's key: `page:tb` is the trial balance's card. */
    public const PAGE = 'page:';

    /**
     * Ready layouts: a name and the panels it puts on the desk, in order. Each is cut to what the person may see; one
     * left with nothing but "waiting for you" is not offered.
     */
    public const READY = [
        'approvals' => [['waiting', 'full'], ['funding', 'full'], ['rates', 'third'], ['recent', 'two_thirds']],
        'treasury' => [['waiting', 'full'], ['liquidity', 'two_thirds'], ['rates', 'third'], ['recent', 'half'], ['page:tills', 'third'], ['page:transfers', 'third']],
        'projects' => [['waiting', 'full'], ['projects', 'full'], ['funding', 'two_thirds'], ['tracking', 'third']],
        'funding' => [['waiting', 'full'], ['funding', 'full'], ['tracking', 'half'], ['page:contracts', 'third'], ['page:donors', 'third']],
    ];

    public function __construct(private readonly ProjectAccess $access) {}

    /**
     * The panels the person may put on their desk (page cards aside).
     *
     * @return list<string>
     */
    public function available(User $user): array
    {
        return array_values(array_filter(array_keys(self::PANELS), fn (string $panel): bool => $this->allows($user, $panel)));
    }

    /**
     * The screens the person may put on their desk as page cards: those of the menu they may open.
     *
     * @return list<string> screen slugs
     */
    public function pages(User $user): array
    {
        $pages = [];
        foreach (Navigation::visibleGroups($user) as $screens) {
            array_push($pages, ...$screens);
        }

        return array_values(array_unique($pages));
    }

    /**
     * The person's desk: what they arranged, without the panels they may no longer see, or else the default layout.
     * Pinned panels come first.
     *
     * @return list<Entry>
     */
    public function layoutFor(User $user): array
    {
        $saved = $this->saved($user);

        if ($saved === null) {
            return $this->defaultFor($user);
        }

        return $this->pinnedFirst(array_values(array_filter($this->clean($saved), fn (array $entry): bool => $this->allows($user, $entry['panel']))));
    }

    /** Whether the person is on the default layout (never arranged theirs, or went back to it). */
    public function isDefault(User $user): bool
    {
        return $this->saved($user) === null;
    }

    /**
     * The default layout: every panel the person may see, in the default order and size.
     *
     * @return list<Entry>
     */
    public function defaultFor(User $user): array
    {
        return array_map(fn (string $panel): array => $this->entry($panel, self::PANELS[$panel]['size']), $this->available($user));
    }

    /**
     * The ready layouts offered to the person, each cut to what they may see.
     *
     * @return array<string, list<Entry>>
     */
    public function readyFor(User $user): array
    {
        $ready = [];

        foreach (self::READY as $key => $entries) {
            $layout = [];
            foreach ($entries as [$panel, $size]) {
                if ($this->allows($user, $panel)) {
                    $layout[] = $this->entry($panel, $size);
                }
            }

            if (count($layout) > 1) {
                $ready[$key] = $layout;
            }
        }

        return $ready;
    }

    /** Whether the person's arrangement can be kept (the column is there). */
    public function canSave(): bool
    {
        return Schema::hasTable('web_user_profiles') && Schema::hasColumn('web_user_profiles', 'desk_layout');
    }

    /**
     * Keeps the person's arrangement; null puts them back on the default layout.
     *
     * @param  list<array<string, mixed>>|null  $layout
     */
    public function save(User $user, ?array $layout): void
    {
        if (! $this->canSave()) {
            return;
        }

        WebUserProfile::query()->updateOrCreate(
            ['user_id' => (int) $user->getKey()],
            ['desk_layout' => $layout === null ? null : $this->pinnedFirst(array_values(array_filter($this->clean($layout), fn (array $entry): bool => $this->allows($user, $entry['panel']))))],
        );
    }

    /** Whether a panel, or a page card, is for this person: each follows the screen it comes from. */
    public function allows(User $user, string $panel): bool
    {
        if (str_starts_with($panel, self::PAGE)) {
            return in_array(substr($panel, strlen(self::PAGE)), $this->pages($user), true);
        }

        return match ($panel) {
            'waiting' => true,
            'liquidity' => $user->canOnScreen('treasury', ScreenAction::View),
            'rates' => $user->canOnScreen('alloc', ScreenAction::View),
            'funding', 'tracking' => $user->canOnScreen('contracts', ScreenAction::View),
            'projects' => $this->access->seesMoney($user),
            'recent' => $user->canOnScreen('vouchers', ScreenAction::View),
            default => false,
        };
    }

    /** The screen of an address of this site (a link dragged onto the desk), when it is one of the menu's. */
    public function screenAt(string $url): ?string
    {
        $path = trim((string) parse_url(trim($url), PHP_URL_PATH), '/');
        if ($path === '') {
            return null;
        }

        foreach (Navigation::slugs() as $slug) {
            if (Navigation::path($slug) === $path) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * @return Entry
     */
    public function entry(string $panel, ?string $size = null, bool $pinned = false, bool $folded = false): array
    {
        $default = str_starts_with($panel, self::PAGE) ? self::PAGE_SIZE : (self::PANELS[$panel]['size'] ?? 'full');

        return ['panel' => $panel, 'size' => in_array($size, self::SIZES, true) ? $size : $default, 'pinned' => $pinned, 'folded' => $folded];
    }

    /** @return list<array<string, mixed>>|null */
    private function saved(User $user): ?array
    {
        if (! $this->canSave()) {
            return null;
        }

        $layout = WebUserProfile::query()->whereKey((int) $user->getKey())->value('desk_layout');
        if (is_string($layout)) {
            $layout = json_decode($layout, true);
        }

        return is_array($layout) ? $layout : null;
    }

    /**
     * Known panels and screens only, once each, with a known size and their flags.
     *
     * @param  array<mixed>  $layout
     * @return list<Entry>
     */
    private function clean(array $layout): array
    {
        $clean = [];
        $screens = Navigation::slugs();

        foreach ($layout as $entry) {
            $panel = is_array($entry) ? (string) ($entry['panel'] ?? '') : '';
            $known = isset(self::PANELS[$panel]) || (str_starts_with($panel, self::PAGE) && in_array(substr($panel, strlen(self::PAGE)), $screens, true));

            if (! $known || in_array($panel, array_column($clean, 'panel'), true)) {
                continue;
            }

            $clean[] = $this->entry($panel, (string) ($entry['size'] ?? ''), (bool) ($entry['pinned'] ?? false), (bool) ($entry['folded'] ?? false));
        }

        return $clean;
    }

    /**
     * The pinned panels first, each group keeping its order.
     *
     * @param  list<Entry>  $layout
     * @return list<Entry>
     */
    private function pinnedFirst(array $layout): array
    {
        return [
            ...array_values(array_filter($layout, fn (array $entry): bool => $entry['pinned'])),
            ...array_values(array_filter($layout, fn (array $entry): bool => ! $entry['pinned'])),
        ];
    }
}
