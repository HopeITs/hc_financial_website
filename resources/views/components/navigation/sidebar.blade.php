@php
    /*
     * The side menu (finance request of 2026-12-02): every page the person may open, in folding groups with their
     * icons and counts; the reports in parts. At its top a search over the pages, the person's favourites and what they
     * opened last (both kept in this browser). It folds to a rail of icons on a desktop. The chart of accounts' tree
     * is on the chart's own page.
     */
    $user = auth()->user();
    $groups = \App\Support\Navigation::visibleGroups($user);
    $badges = \App\Support\Navigation::badges($user);
    $icons = (array) config('navigation.icons');
    $sections = (array) config('navigation.sections');
    $current = request()->routeIs('chart') ? 'chart' : (request()->routeIs('home') ? 'home' : (is_string(request()->route('screen')) ? request()->route('screen') : ''));
    $currentGroup = \App\Support\Navigation::groupOf($current);

    // Every page of the menu, for the favourites and the recent pages the browser remembers.
    $pages = ['home' => ['label' => __('navigation.menu.home'), 'url' => route('home'), 'icon' => 'home']];
    foreach ($groups as $group => $screens) {
        foreach ($screens as $screen) {
            $pages[$screen] = ['label' => __('navigation.screens.'.$screen), 'url' => route(\App\Support\Navigation::routeName($screen)), 'icon' => $icons[$group] ?? 'squares-2x2'];
        }
    }

    // A group's lines, in parts when it has them (the reports); the screens outside every part come first.
    $partsOf = function (string $group, array $screens) use ($sections): array {
        if (! isset($sections[$group])) {
            return ['' => $screens];
        }

        $parts = [];
        $placed = array_merge(...array_values($sections[$group]));
        $loose = array_values(array_diff($screens, $placed));
        if ($loose !== []) {
            $parts[''] = $loose;
        }
        foreach ($sections[$group] as $part => $slugs) {
            $shown = array_values(array_intersect($slugs, $screens));
            if ($shown !== []) {
                $parts[$part] = $shown;
            }
        }

        return $parts;
    };
    $canAllReports = $user?->canOnScreen('reports') ?? false;
@endphp

<flux:sidebar
    sticky
    stashable
    aria-label="{{ __('navigation.menu.title') }}"
    data-navigation-sidebar
    class="side-menu z-50! w-[min(20rem,100vw)]! gap-0! lg:w-(--sidebar-w,18rem)! border-e border-secondary-soft bg-white p-0! text-secondary-dark lg:top-16! lg:h-[calc(100dvh-4rem)]! lg:max-h-[calc(100dvh-4rem)]! dark:border-line dark:bg-surface-1 dark:text-ink"
    x-data="sideMenu({{ \Illuminate\Support\Js::from(['pages' => $pages, 'current' => $current, 'currentGroup' => $currentGroup]) }})"
    data-test="side-menu"
>
    {{-- Folded on a desktop: a rail of the groups' icons; any of them opens the menu again. --}}
    <div class="hidden flex-col items-center gap-1 py-2 lg:tree-collapsed:flex" data-test="menu-rail">
        <flux:button size="sm" variant="ghost" square type="button" icon="chevron-double-right" class="rtl:[&_svg]:-scale-x-100" x-on:click="window.hcSidebar?.setCollapsed(false)" :aria-label="__('navigation.menu.unfold')" :tooltip="__('navigation.menu.unfold')" data-test="tree-open" />
        <a href="{{ route('home') }}" wire:navigate class="side-rail-icon" @if ($current === 'home') aria-current="page" @endif title="{{ __('navigation.menu.home') }}"><flux:icon name="home" variant="outline" class="size-5" /></a>
        @foreach ($groups as $group => $screens)
            <button type="button" class="side-rail-icon" @if ($group === $currentGroup) aria-current="page" @endif title="{{ __('navigation.groups.'.$group) }}" x-on:click="window.hcSidebar?.setCollapsed(false); open['{{ $group }}'] = true">
                <flux:icon :name="$icons[$group] ?? 'squares-2x2'" variant="outline" class="size-5" />
            </button>
        @endforeach
    </div>

    <div class="flex shrink-0 items-center gap-2 border-b border-secondary-soft p-3 lg:tree-collapsed:hidden dark:border-line">
        <div class="relative min-w-0 flex-1">
            <flux:icon name="magnifying-glass" variant="micro" class="pointer-events-none absolute start-2.5 top-1/2 size-4 -translate-y-1/2 text-secondary-light" />
            <input
                type="search"
                x-model="q"
                x-on:keydown.enter.prevent="openFirst()"
                placeholder="{{ __('navigation.menu.search') }}"
                aria-label="{{ __('navigation.menu.search') }}"
                class="w-full rounded-lg border border-secondary-soft bg-white py-2 ps-8 pe-3 text-sm text-secondary-dark placeholder:text-secondary-light dark:border-line dark:bg-surface-0 dark:text-ink"
                data-test="menu-search"
            >
        </div>
        <flux:button size="sm" variant="ghost" square type="button" icon="chevron-double-left" class="hidden! lg:inline-flex! rtl:[&_svg]:-scale-x-100" x-on:click="window.hcSidebar?.setCollapsed(true)" :aria-label="__('navigation.menu.fold')" :tooltip="__('navigation.menu.fold')" data-test="tree-close" />
        <flux:sidebar.toggle class="size-11! touch-manipulation lg:hidden" icon="x-mark" />
    </div>

    <nav class="min-h-0 flex-1 overflow-y-auto p-2 lg:tree-collapsed:hidden" aria-label="{{ __('navigation.menu.title') }}" data-test="menu-groups">
        <a href="{{ route('home') }}" wire:navigate class="side-link" @if ($current === 'home') aria-current="page" @endif x-show="q === ''" data-test="menu-home">
            <flux:icon name="home" variant="outline" class="size-5 shrink-0" />
            <span class="min-w-0 flex-1 truncate">{{ __('navigation.menu.home') }}</span>
        </a>

        {{-- The favourites and the recent pages, from this browser. --}}
        <template x-if="q === '' && favourites.length > 0">
            <div class="side-group" data-test="menu-favourites">
                <p class="side-part">{{ __('navigation.menu.favourites') }}</p>
                <template x-for="slug in favourites" :key="'fav-' + slug">
                    <a :href="pages[slug].url" wire:navigate class="side-link" :aria-current="slug === current ? 'page' : null">
                        <flux:icon name="star" variant="solid" class="size-4 shrink-0 text-amber-500" />
                        <span class="min-w-0 flex-1 truncate" x-text="pages[slug].label"></span>
                    </a>
                </template>
            </div>
        </template>
        <template x-if="q === '' && recentShown.length > 0">
            <div class="side-group" data-test="menu-recent">
                <p class="side-part">{{ __('navigation.menu.recent') }}</p>
                <template x-for="slug in recentShown" :key="'recent-' + slug">
                    <a :href="pages[slug].url" wire:navigate class="side-link side-link-quiet">
                        <flux:icon name="clock" variant="micro" class="size-4 shrink-0 text-secondary-light" />
                        <span class="min-w-0 flex-1 truncate" x-text="pages[slug].label"></span>
                    </a>
                </template>
            </div>
        </template>

        @foreach ($groups as $group => $screens)
            @php($groupCount = collect($screens)->sum(fn ($slug) => $badges[$slug] ?? 0))
            <div class="side-group" x-show="groupShown(@js($screens))" data-test="menu-{{ $group }}">
                <button type="button" class="side-head" x-on:click="toggle('{{ $group }}')" x-bind:aria-expanded="isOpen('{{ $group }}').toString()" @if ($group === $currentGroup) data-current @endif>
                    <flux:icon :name="$icons[$group] ?? 'squares-2x2'" variant="outline" class="size-5 shrink-0" />
                    <span class="min-w-0 flex-1 truncate text-start">{{ __('navigation.groups.'.$group) }}</span>
                    @if ($groupCount > 0)
                        <span class="nav-badge" data-test="badge-{{ $group }}">{{ $groupCount }}</span>
                    @endif
                    <flux:icon name="chevron-down" variant="micro" class="size-4 shrink-0 opacity-60 transition-transform" x-bind:class="isOpen('{{ $group }}') ? '' : '-rotate-90 rtl:rotate-90'" />
                </button>

                <div x-show="isOpen('{{ $group }}')" x-cloak class="side-lines">
                    @foreach ($partsOf($group, $screens) as $part => $slugs)
                        @if ($part !== '')
                            <p class="side-part" x-show="q === ''">{{ __('navigation.menu.sections.'.$part) }}</p>
                        @endif
                        @foreach ($slugs as $screen)
                            <div class="side-line group/line" x-show="matches('{{ $screen }}')" wire:key="menu-{{ $screen }}">
                                <a href="{{ route(\App\Support\Navigation::routeName($screen)) }}" wire:navigate class="side-link" @if ($current === $screen) aria-current="page" @endif data-test="menu-link-{{ $screen }}">
                                    <span class="min-w-0 flex-1 truncate">{{ __('navigation.screens.'.$screen) }}</span>
                                    @if (($badges[$screen] ?? 0) > 0)
                                        <span class="nav-badge" data-test="badge-{{ $screen }}">{{ $badges[$screen] }}</span>
                                    @endif
                                </a>
                                <button type="button" class="side-pin" x-on:click="pin('{{ $screen }}')" x-bind:data-pinned="favourites.includes('{{ $screen }}')" x-bind:aria-label="favourites.includes('{{ $screen }}') ? @js(__('navigation.menu.unpin')) : @js(__('navigation.menu.pin'))" x-bind:title="favourites.includes('{{ $screen }}') ? @js(__('navigation.menu.unpin')) : @js(__('navigation.menu.pin'))">
                                    <flux:icon name="star" variant="micro" class="size-4" />
                                </button>
                            </div>
                        @endforeach
                    @endforeach
                    @if ($group === 'reports' && $canAllReports)
                        <a href="{{ route(\App\Support\Navigation::routeName('reports')) }}" wire:navigate class="side-link side-link-more" x-show="q === ''" @if ($current === 'reports') aria-current="page" @endif data-test="menu-all-reports">
                            <span class="min-w-0 flex-1 truncate">{{ __('navigation.menu.all_reports') }}</span>
                            <flux:icon name="arrow-left" variant="micro" class="size-4 ltr:rotate-180" />
                        </a>
                    @endif
                </div>
            </div>
        @endforeach

        <p x-show="q !== '' && ! anyMatch()" x-cloak class="px-3 py-3 text-sm text-secondary-medium dark:text-ink-muted">{{ __('navigation.menu.no_match') }}</p>
    </nav>

    {{-- Drag (or use the arrow keys on) this edge to resize the menu; double-click resets it. --}}
    <div
        x-data="sidebarResize"
        role="separator"
        aria-orientation="vertical"
        aria-label="{{ __('chart.resize') }}"
        tabindex="0"
        data-test="sidebar-resizer"
        class="absolute inset-y-0 -end-1 z-10 hidden w-2 cursor-col-resize touch-none transition-colors hover:bg-primary/30 focus-visible:bg-primary/40 focus-visible:outline-none lg:block lg:tree-collapsed:hidden"
        :class="dragging && 'bg-primary/40'"
        x-on:pointerdown="start($event)"
        x-on:dblclick="reset()"
        x-on:keydown.arrow-right.prevent="nudge(1)"
        x-on:keydown.arrow-left.prevent="nudge(-1)"
    ></div>
</flux:sidebar>
