@php
    /*
     * Every report the person may open, with a search over their names and descriptions and the person's favourite
     * reports on top (finance request of 2026-12-10). The favourites are the side menu's own, kept in this browser,
     * so a star set here shows in the menu and the other way round.
     */
    $catalog = [];
    foreach ($sections as $section => $reports) {
        foreach ($reports as $slug => $report) {
            $catalog[$slug] = [
                'label' => __('navigation.screens.'.$slug),
                'text' => __('navigation.screens.'.$slug).' '.(\Illuminate\Support\Facades\Lang::has('navigation.descriptions.'.$slug) ? __('navigation.descriptions.'.$slug) : ''),
            ];
        }
    }
@endphp

<div
    class="flex flex-col gap-6 px-4 pb-10 lg:px-8"
    data-test="reports-home"
    x-data="{
        q: '',
        catalog: {{ \Illuminate\Support\Js::from($catalog) }},
        favourites: [],
        plain(text) { return String(text ?? '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim(); },
        init() {
            try { const saved = JSON.parse(localStorage.getItem('hc.menu.favourites') ?? '[]'); this.favourites = Array.isArray(saved) ? saved : []; } catch { this.favourites = []; }
        },
        matches(slug) { return this.q === '' || this.plain(this.catalog[slug]?.text).includes(this.plain(this.q)); },
        anyMatch() { return Object.keys(this.catalog).some((slug) => this.matches(slug)); },
        isFavourite(slug) { return this.favourites.includes(slug); },
        get shownFavourites() { return this.favourites.filter((slug) => this.catalog[slug]); },
        pin(slug) {
            this.favourites = this.isFavourite(slug) ? this.favourites.filter((key) => key !== slug) : [...this.favourites, slug];
            try { localStorage.setItem('hc.menu.favourites', JSON.stringify(this.favourites)); } catch {}
        },
    }"
>
    <x-ui.page-header :title="__('navigation.screens.reports')" :subtitle="__('reports_home.intro')" />

    @if ($sections !== [])
        <x-ui.form-input
            type="search"
            :label="__('reports_home.search')"
            :placeholder="__('reports_home.search_hint')"
            x-model="q"
            x-on:keydown.escape="q = ''"
            class="max-w-md"
            data-test="reports-search"
        />

        <p class="text-sm text-secondary-medium dark:text-ink-muted" x-show="! anyMatch()" x-cloak data-test="reports-no-match">{{ __('reports_home.no_match') }}</p>

        {{-- The person's favourite reports, first. --}}
        <section class="flex flex-col gap-3" x-show="q === '' && shownFavourites.length > 0" x-cloak data-test="reports-favourites">
            <div>
                <h2 class="font-semibold text-secondary-dark dark:text-ink">{{ __('reports_home.favourites') }}</h2>
                <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('reports_home.favourites_hint') }}</p>
            </div>
            <ul role="list" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($sections as $reports)
                    @foreach ($reports as $slug => $report)
                        <li wire:key="favourite-{{ $slug }}" x-show="isFavourite(@js($slug))">
                            <x-reports.card :slug="$slug" :report="$report" test-prefix="favourite" />
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </section>
    @endif

    @forelse ($sections as $section => $reports)
        <section class="flex flex-col gap-3" data-test="reports-{{ $section }}" x-show="{{ \Illuminate\Support\Js::from(array_keys($reports)) }}.some((slug) => matches(slug))">
            <div>
                <h2 class="font-semibold text-secondary-dark dark:text-ink">{{ __('reports_home.sections.'.$section.'.title') }}</h2>
                <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('reports_home.sections.'.$section.'.hint') }}</p>
            </div>
            <ul role="list" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($reports as $slug => $report)
                    <li wire:key="report-{{ $slug }}" x-show="matches(@js($slug))">
                        <x-reports.card :slug="$slug" :report="$report" />
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <x-ui.empty-state icon="chart-bar" :heading="__('reports_home.none')" />
    @endforelse
</div>
