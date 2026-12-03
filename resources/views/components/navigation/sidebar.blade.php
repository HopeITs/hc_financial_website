@php
    /*
     * The side menu (finance request of 2026-12-02): every page the person may open, in folding groups with their
     * icons and counts; the reports in parts. At its top a search over the pages, the person's favourites and what they
     * opened last (both kept in this browser). It folds to a rail of icons on a desktop. The chart of accounts' tree
     * is on the chart's own page.
     *
     * Its behaviour and its look are written here, in the page itself, not in the built front-end files: the menu then
     * works as soon as the page is served, whether or not the front end was built again (finance report of 2026-12-02:
     * the menu opened empty on a server whose front end was not rebuilt).
     */
    $user = auth()->user();
    $groups = \App\Support\Navigation::visibleGroups($user);
    $badges = \App\Support\Navigation::badges($user);
    $icons = (array) config('navigation.icons');
    $sections = (array) config('navigation.sections');
    $current = request()->routeIs('chart') ? 'chart' : (request()->routeIs('home') ? 'home' : (is_string(request()->route('screen')) ? request()->route('screen') : ''));
    $currentGroup = \App\Support\Navigation::groupOf($current);

    // Every page of the menu, for the search, the favourites and the recent pages the browser remembers.
    $pages = ['home' => ['label' => __('navigation.menu.home'), 'url' => route('home')]];
    foreach ($groups as $group => $screens) {
        foreach ($screens as $screen) {
            $pages[$screen] = ['label' => __('navigation.screens.'.$screen), 'url' => route(\App\Support\Navigation::routeName($screen))];
        }
    }

    // A group's lines, in parts when it has them (the reports); the screens outside every part come first.
    $partsOf = function (string $group, array $screens) use ($sections): array {
        if (! isset($sections[$group])) {
            return ['' => $screens];
        }

        $parts = [];
        $loose = array_values(array_diff($screens, array_merge(...array_values($sections[$group]))));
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
    // A group's own page, linked at the end of its lines: every report, every operation in its order (2026-12-02).
    $overview = ['operations' => 'operations', 'reports' => 'reports'];
@endphp

<style>
    /* The side menu: its own look, so it never depends on a rebuilt stylesheet. Colours come from the theme tokens. */
    .side-menu { display: flex; flex-direction: column; }
    .side-top { display: flex; flex-shrink: 0; align-items: center; gap: 0.5rem; padding: 0.75rem; border-bottom: 1px solid var(--color-secondary-soft); }
    .side-find { position: relative; min-width: 0; flex: 1; }
    .side-find-icon { position: absolute; inset-inline-start: 0.625rem; top: 50%; width: 1rem; height: 1rem; transform: translateY(-50%); color: var(--color-secondary-light); pointer-events: none; }
    .side-find input { width: 100%; border: 1px solid var(--color-secondary-soft); border-radius: 0.625rem; background: var(--color-white); padding-block: 0.5rem; padding-inline: 2rem 0.75rem; font-size: 0.875rem; color: var(--color-secondary-dark); }
    .side-find input::placeholder { color: var(--color-secondary-light); }
    .side-find input:focus { outline: 2px solid var(--color-primary); outline-offset: 1px; }
    .side-nav { min-height: 0; flex: 1; overflow-y: auto; padding: 0.5rem; }
    .side-group { margin-top: 0.125rem; }
    .side-head { display: flex; width: 100%; min-height: 2.5rem; align-items: center; gap: 0.625rem; border: 0; border-radius: 0.625rem; background: transparent; padding: 0.375rem 0.625rem; font: inherit; font-size: 0.875rem; font-weight: 700; color: var(--color-secondary-dark); text-align: start; cursor: pointer; }
    .side-head:hover, .side-head:focus-visible { background: var(--color-surface-2); outline: none; }
    .side-head[data-current] { color: var(--color-primary); }
    .side-head-label { min-width: 0; flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .side-chevron { width: 1rem; height: 1rem; flex-shrink: 0; opacity: 0.6; transition: transform 0.15s; }
    .side-chevron[data-closed] { transform: rotate(-90deg); }
    [dir='rtl'] .side-chevron[data-closed] { transform: rotate(90deg); }
    .side-icon { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
    .side-lines { margin-inline-start: 1.25rem; padding-inline-start: 0.5rem; padding-bottom: 0.25rem; border-inline-start: 1px solid var(--color-secondary-soft); }
    .side-part { margin: 0; padding: 0.625rem 0.625rem 0.25rem; font-size: 0.6875rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: var(--color-secondary-light); }
    [dir='rtl'] .side-part { font-size: 0.75rem; letter-spacing: 0; }
    .side-line { position: relative; display: flex; align-items: center; }
    .side-link { display: flex; min-height: 2.25rem; min-width: 0; flex: 1; align-items: center; gap: 0.5rem; border-radius: 0.5rem; padding: 0.375rem 0.625rem; font-size: 0.875rem; color: var(--color-secondary-medium); text-decoration: none; }
    .side-link:hover { background: var(--color-surface-2); color: var(--color-secondary-dark); }
    .side-link[aria-current='page'] { background: var(--color-surface-2); color: var(--color-primary); font-weight: 700; box-shadow: inset 3px 0 0 var(--color-primary); }
    [dir='rtl'] .side-link[aria-current='page'] { box-shadow: inset -3px 0 0 var(--color-primary); }
    .side-link-top { font-weight: 700; color: var(--color-secondary-dark); }
    .side-link-label { min-width: 0; flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .side-link-more { font-weight: 600; color: var(--color-primary); }
    .side-small { width: 1rem; height: 1rem; flex-shrink: 0; }
    .side-star { color: var(--color-status-warn); }
    .side-pin { display: grid; width: 1.75rem; height: 1.75rem; flex-shrink: 0; place-items: center; border: 0; border-radius: 0.375rem; background: transparent; color: var(--color-secondary-light); opacity: 0; cursor: pointer; }
    .side-line:hover .side-pin, .side-pin:focus-visible, .side-pin[data-pinned='true'] { opacity: 1; }
    .side-pin[data-pinned='true'] { color: var(--color-status-warn); }
    .side-pin:hover { color: var(--color-primary); }
    @media (pointer: coarse) { .side-pin { opacity: 1; } }
    .side-count { display: inline-flex; min-width: 1.25rem; justify-content: center; border-radius: 9999px; background: var(--color-primary); padding: 0 0.375rem; font-size: 0.6875rem; font-weight: 700; line-height: 1.25rem; color: var(--color-white); }
    .side-empty { padding: 0.75rem; font-size: 0.875rem; color: var(--color-secondary-medium); }
    .side-rail { display: none; flex-direction: column; align-items: center; gap: 0.25rem; padding: 0.5rem 0; }
    .side-rail-icon { display: grid; width: 2.5rem; height: 2.5rem; place-items: center; border: 0; border-radius: 0.625rem; background: transparent; color: var(--color-secondary-medium); cursor: pointer; }
    .side-rail-icon:hover, .side-rail-icon[aria-current='page'] { background: var(--color-surface-2); color: var(--color-primary); }
    @media (min-width: 64rem) {
        [data-tree-collapsed] .side-rail { display: flex; }
        [data-tree-collapsed] .side-top, [data-tree-collapsed] .side-nav { display: none; }
    }
    .dark .side-top, .dark .side-lines { border-color: var(--color-line); }
    .dark .side-find input { border-color: var(--color-line); background: var(--color-surface-0); color: var(--color-ink); }
    .dark .side-head, .dark .side-link-top { color: var(--color-ink); }
    .dark .side-link { color: var(--color-ink-muted); }
    .dark .side-link:hover { color: var(--color-ink); }
    .dark .side-head[data-current], .dark .side-link[aria-current='page'], .dark .side-link-more { color: var(--color-brand-text); }
</style>

<script>
    // The side menu's behaviour: open groups, favourites and recent pages kept in this browser, and the search.
    (() => {
        const read = (key, fallback) => { try { return JSON.parse(localStorage.getItem(key) ?? 'null') ?? fallback; } catch { return fallback; } };
        const write = (key, value) => { try { localStorage.setItem(key, JSON.stringify(value)); } catch {} };
        const plain = (text) => String(text ?? '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();

        const register = () => window.Alpine.data('sideMenu', ({ pages, current, currentGroup }) => ({
            pages, current, q: '', open: {}, favourites: [], recent: [],
            init() {
                const saved = read('hc.menu.open', {});
                this.open = saved && typeof saved === 'object' && ! Array.isArray(saved) ? saved : {};
                if (currentGroup) { this.open[currentGroup] = true; }
                const favourites = read('hc.menu.favourites', []);
                this.favourites = (Array.isArray(favourites) ? favourites : []).filter((slug) => this.pages[slug]);
                const recent = read('hc.menu.recent', []);
                this.recent = [current, ...(Array.isArray(recent) ? recent : []).filter((slug) => slug !== current)].filter((slug) => this.pages[slug]).slice(0, 6);
                write('hc.menu.recent', this.recent);
                this.$nextTick(() => this.$el.querySelector('.side-nav [aria-current="page"]')?.scrollIntoView({ block: 'nearest' }));
            },
            get recentShown() { return this.recent.filter((slug) => slug !== this.current && slug !== 'home' && ! this.favourites.includes(slug)).slice(0, 5); },
            isOpen(group) { return this.q !== '' || !! this.open[group]; },
            toggle(group) { this.open[group] = ! this.open[group]; write('hc.menu.open', this.open); },
            matches(slug) { return this.q === '' || plain(this.pages[slug]?.label).includes(plain(this.q)); },
            groupShown(slugs) { return slugs.some((slug) => this.matches(slug)); },
            anyMatch() { return Object.keys(this.pages).some((slug) => slug !== 'home' && this.matches(slug)); },
            openFirst() {
                const slug = Object.keys(this.pages).find((key) => key !== 'home' && this.matches(key));
                if (slug) { window.Livewire ? window.Livewire.navigate(this.pages[slug].url) : (window.location.href = this.pages[slug].url); }
            },
            pin(slug) {
                this.favourites = this.favourites.includes(slug) ? this.favourites.filter((key) => key !== slug) : [...this.favourites, slug];
                write('hc.menu.favourites', this.favourites);
            },
            unfold(group = null) {
                window.hcSidebar?.setCollapsed(false);
                if (group) { this.open[group] = true; write('hc.menu.open', this.open); }
            },
        }));

        if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register, { once: true }); }
    })();
</script>

<flux:sidebar
    sticky
    stashable
    aria-label="{{ __('navigation.menu.title') }}"
    data-navigation-sidebar
    class="side-menu z-50! w-[min(20rem,100vw)]! gap-0! lg:w-(--sidebar-w,18rem)! border-e border-secondary-soft bg-white p-0! text-secondary-dark lg:top-16! lg:h-[calc(100dvh-4rem)]! lg:max-h-[calc(100dvh-4rem)]! dark:border-line dark:bg-surface-1 dark:text-ink"
    x-data="sideMenu({{ \Illuminate\Support\Js::from(['pages' => $pages, 'current' => $current, 'currentGroup' => $currentGroup]) }})"
    data-test="side-menu"
>
    {{-- Folded on a desktop: a rail of the groups' icons; any of them opens the menu at its group. --}}
    <div class="side-rail" data-test="menu-rail">
        <button type="button" class="side-rail-icon" x-on:click="unfold()" title="{{ __('navigation.menu.unfold') }}" aria-label="{{ __('navigation.menu.unfold') }}" data-test="tree-open">
            <flux:icon name="chevron-double-right" variant="outline" class="side-icon rtl:-scale-x-100" />
        </button>
        <a href="{{ route('home') }}" wire:navigate class="side-rail-icon" @if ($current === 'home') aria-current="page" @endif title="{{ __('navigation.menu.home') }}">
            <flux:icon name="home" variant="outline" class="side-icon" />
        </a>
        @foreach ($groups as $group => $screens)
            <button type="button" class="side-rail-icon" @if ($group === $currentGroup) aria-current="page" @endif title="{{ __('navigation.groups.'.$group) }}" x-on:click="unfold('{{ $group }}')">
                <flux:icon :name="$icons[$group] ?? 'squares-2x2'" variant="outline" class="side-icon" />
            </button>
        @endforeach
    </div>

    <div class="side-top">
        <label class="side-find">
            <flux:icon name="magnifying-glass" variant="micro" class="side-find-icon" />
            <input type="search" x-model="q" x-on:keydown.enter.prevent="openFirst()" x-on:keydown.escape="q = ''" placeholder="{{ __('navigation.menu.search') }}" aria-label="{{ __('navigation.menu.search') }}" data-test="menu-search">
        </label>
        <flux:button size="sm" variant="ghost" square type="button" icon="chevron-double-left" class="hidden! lg:inline-flex! rtl:[&_svg]:-scale-x-100" x-on:click="window.hcSidebar?.setCollapsed(true)" :aria-label="__('navigation.menu.fold')" :tooltip="__('navigation.menu.fold')" data-test="tree-close" />
        <flux:sidebar.toggle class="size-11! touch-manipulation lg:hidden" icon="x-mark" />
    </div>

    <nav class="side-nav" aria-label="{{ __('navigation.menu.title') }}" data-test="menu-groups">
        <a href="{{ route('home') }}" wire:navigate.hover class="side-link side-link-top" @if ($current === 'home') aria-current="page" @endif x-show="q === ''" data-test="menu-home">
            <flux:icon name="home" variant="outline" class="side-icon" />
            <span class="side-link-label">{{ __('navigation.menu.home') }}</span>
        </a>

        {{-- The favourites and the recent pages, from this browser. --}}
        <template x-if="q === '' && favourites.length > 0">
            <div class="side-group" data-test="menu-favourites">
                <p class="side-part">{{ __('navigation.menu.favourites') }}</p>
                <template x-for="slug in favourites" :key="'fav-' + slug">
                    <a :href="pages[slug].url" wire:navigate.hover class="side-link" :aria-current="slug === current ? 'page' : null">
                        <flux:icon name="star" variant="solid" class="side-small side-star" />
                        <span class="side-link-label" x-text="pages[slug].label"></span>
                    </a>
                </template>
            </div>
        </template>
        <template x-if="q === '' && recentShown.length > 0">
            <div class="side-group" data-test="menu-recent">
                <p class="side-part">{{ __('navigation.menu.recent') }}</p>
                <template x-for="slug in recentShown" :key="'recent-' + slug">
                    <a :href="pages[slug].url" wire:navigate.hover class="side-link">
                        <flux:icon name="clock" variant="micro" class="side-small" />
                        <span class="side-link-label" x-text="pages[slug].label"></span>
                    </a>
                </template>
            </div>
        </template>

        @foreach ($groups as $group => $screens)
            @php($groupCount = collect($screens)->sum(fn ($slug) => $badges[$slug] ?? 0))
            <div class="side-group" x-show="groupShown({{ \Illuminate\Support\Js::from($screens) }})" data-test="menu-{{ $group }}">
                <button type="button" class="side-head" x-on:click="toggle('{{ $group }}')" x-bind:aria-expanded="isOpen('{{ $group }}').toString()" @if ($group === $currentGroup) data-current @endif>
                    <flux:icon :name="$icons[$group] ?? 'squares-2x2'" variant="outline" class="side-icon" />
                    <span class="side-head-label">{{ __('navigation.groups.'.$group) }}</span>
                    @if ($groupCount > 0)
                        <span class="side-count nav-badge" data-test="badge-{{ $group }}">{{ $groupCount }}</span>
                    @endif
                    <flux:icon name="chevron-down" variant="micro" class="side-chevron" x-bind:data-closed="! isOpen('{{ $group }}')" />
                </button>

                {{-- The group of the page on screen is open from the start, before the menu's script runs. --}}
                <div class="side-lines" @if ($group !== $currentGroup) hidden @endif x-bind:hidden="! isOpen('{{ $group }}')">
                    @foreach ($partsOf($group, $screens) as $part => $slugs)
                        @if ($part !== '')
                            <p class="side-part" x-show="q === ''">{{ __('navigation.menu.sections.'.$part) }}</p>
                        @endif
                        @foreach ($slugs as $screen)
                            <div class="side-line" x-show="matches('{{ $screen }}')" wire:key="menu-{{ $screen }}">
                                <a href="{{ route(\App\Support\Navigation::routeName($screen)) }}" wire:navigate.hover class="side-link" @if ($current === $screen) aria-current="page" @endif data-test="menu-link-{{ $screen }}">
                                    <span class="side-link-label">{{ __('navigation.screens.'.$screen) }}</span>
                                    @if (($badges[$screen] ?? 0) > 0)
                                        <span class="side-count nav-badge" data-test="badge-{{ $screen }}">{{ $badges[$screen] }}</span>
                                    @endif
                                </a>
                                <button type="button" class="side-pin" x-on:click="pin('{{ $screen }}')" x-bind:data-pinned="favourites.includes('{{ $screen }}')" x-bind:title="favourites.includes('{{ $screen }}') ? {{ \Illuminate\Support\Js::from(__('navigation.menu.unpin')) }} : {{ \Illuminate\Support\Js::from(__('navigation.menu.pin')) }}" aria-label="{{ __('navigation.menu.pin') }}">
                                    <flux:icon name="star" variant="micro" class="side-small" />
                                </button>
                            </div>
                        @endforeach
                    @endforeach
                    {{-- The group's own page, at the end of its lines: "All reports", "All operations" (2026-12-02). --}}
                    @if (isset($overview[$group]) && ($user?->canOnScreen($overview[$group]) ?? false))
                        <a href="{{ route(\App\Support\Navigation::routeName($overview[$group])) }}" wire:navigate.hover class="side-link side-link-more" x-show="q === ''" @if ($current === $overview[$group]) aria-current="page" @endif data-test="menu-all-{{ $group }}">
                            <span class="side-link-label">{{ __('navigation.menu.all_'.$group) }}</span>
                            <flux:icon name="arrow-right" variant="micro" class="side-small rtl:-scale-x-100" />
                        </a>
                    @endif
                </div>
            </div>
        @endforeach

        <p class="side-empty" x-show="q !== '' && ! anyMatch()" x-cloak>{{ __('navigation.menu.no_match') }}</p>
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
