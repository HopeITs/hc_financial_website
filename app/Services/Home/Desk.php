<?php

namespace App\Services\Home;

use App\Enums\ScreenAction;
use App\Models\User;
use App\Models\WebUserProfile;
use App\Services\Projects\ProjectAccess;
use Illuminate\Support\Facades\Schema;

/**
 * The home page as a desk (finance request of 2026-12-01, in the manner of HC Tracking's Desk): panels on a twelve
 * column grid, each person's own arrangement kept on their profile (`web_user_profiles.desk_layout`). Someone who never
 * arranged theirs gets the default layout, cut to the panels their role may see, so each role starts with what fits it.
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

    public function __construct(private readonly ProjectAccess $access) {}

    /**
     * The panels the person may put on their desk.
     *
     * @return list<string>
     */
    public function available(User $user): array
    {
        return array_values(array_filter(array_keys(self::PANELS), fn (string $panel): bool => $this->allows($user, $panel)));
    }

    /**
     * The person's desk: what they arranged, without the panels they may no longer see, or else the default layout.
     *
     * @return list<array{panel: string, size: string}>
     */
    public function layoutFor(User $user): array
    {
        $available = $this->available($user);
        $saved = $this->saved($user);

        if ($saved === null) {
            return $this->defaultFor($user);
        }

        return array_values(array_filter($this->clean($saved), fn (array $entry): bool => in_array($entry['panel'], $available, true)));
    }

    /**
     * The default layout: every panel the person may see, in the default order and size.
     *
     * @return list<array{panel: string, size: string}>
     */
    public function defaultFor(User $user): array
    {
        return array_map(fn (string $panel): array => ['panel' => $panel, 'size' => self::PANELS[$panel]['size']], $this->available($user));
    }

    /** Whether the person's arrangement can be kept (the column is there). */
    public function canSave(): bool
    {
        return Schema::hasTable('web_user_profiles') && Schema::hasColumn('web_user_profiles', 'desk_layout');
    }

    /**
     * Keeps the person's arrangement; null puts them back on the default layout.
     *
     * @param  list<array{panel: string, size: string}>|null  $layout
     */
    public function save(User $user, ?array $layout): void
    {
        if (! $this->canSave()) {
            return;
        }

        WebUserProfile::query()->updateOrCreate(
            ['user_id' => (int) $user->getKey()],
            ['desk_layout' => $layout === null ? null : $this->clean($layout)],
        );
    }

    /** Whether a panel is for this person: each follows the screen it comes from. */
    public function allows(User $user, string $panel): bool
    {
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

    /** @return list<array{panel: string, size: string}>|null */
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
     * Known panels only, once each, with a known size.
     *
     * @param  array<mixed>  $layout
     * @return list<array{panel: string, size: string}>
     */
    private function clean(array $layout): array
    {
        $clean = [];
        foreach ($layout as $entry) {
            $panel = is_array($entry) ? (string) ($entry['panel'] ?? '') : '';
            if (! isset(self::PANELS[$panel]) || in_array($panel, array_column($clean, 'panel'), true)) {
                continue;
            }

            $size = (string) ($entry['size'] ?? '');
            $clean[] = ['panel' => $panel, 'size' => in_array($size, self::SIZES, true) ? $size : self::PANELS[$panel]['size']];
        }

        return $clean;
    }
}
