@php
    // The width each panel size takes on the desk's twelve columns (one column on phones).
    $spans = [
        'third' => 'lg:col-span-6 2xl:col-span-4',
        'half' => 'lg:col-span-6',
        'two_thirds' => 'lg:col-span-12 2xl:col-span-8',
        'full' => 'lg:col-span-12',
    ];
@endphp
<div class="flex flex-col gap-8 px-4 pb-12 lg:px-8" data-test="home-desk">
    <x-ui.report-loading />

    {{-- The greeting: the day, who is here, and one sentence on what needs them today (in the manner of HC Tracking's Desk). --}}
    <section class="flex flex-col gap-5 pt-2" data-test="home-hello">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-2">
                <p class="text-xs font-bold uppercase tracking-widest text-secondary-light rtl:text-sm rtl:tracking-normal dark:text-ink-faint">{{ $today }}</p>
                <h1 class="text-3xl font-extrabold leading-tight text-secondary-dark sm:text-4xl dark:text-ink">{{ $greeting }}</h1>
                <livewire:home-panels panel="headline" :key="'home-headline'" />
            </div>
            <div class="flex items-center gap-2">
                @if ($customizing)
                    <x-ui.button size="sm" tone="ghost" icon="arrow-uturn-left" wire:click="resetDesk" wire:confirm="{{ __('home.desk.reset_confirm') }}" data-test="desk-reset">{{ __('home.desk.reset') }}</x-ui.button>
                @endif
                <x-ui.button size="sm" :tone="$customizing ? 'primary' : 'secondary'" :icon="$customizing ? 'check' : 'squares-2x2'" wire:click="customize" data-test="desk-customize">{{ $customizing ? __('home.desk.done') : __('home.desk.customize') }}</x-ui.button>
            </div>
        </div>

        @if ($actions !== [])
            <nav aria-label="{{ __('home.quick.title') }}" class="flex flex-wrap items-center gap-2.5" data-test="home-quick">
                <span class="me-1 text-xs font-extrabold uppercase tracking-widest text-secondary-medium rtl:text-sm rtl:tracking-normal dark:text-ink-muted">{{ __('home.desk.start') }}</span>
                @foreach ($actions as $action)
                    <a href="{{ $action['url'] }}" wire:navigate wire:key="quick-{{ $action['slug'] }}" class="inline-flex h-9 items-center gap-2 rounded-full border border-secondary-soft bg-white ps-3 pe-4 text-sm font-bold whitespace-nowrap text-secondary-dark transition-colors hover:border-secondary-medium hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-primary dark:border-line dark:bg-surface-1 dark:text-ink dark:hover:bg-white/[0.04]" data-test="quick-{{ $action['slug'] }}">
                        <flux:icon :name="$action['icon']" variant="mini" class="size-4 text-primary dark:text-brand-text" />
                        {{ __('navigation.screens.'.$action['slug']) }}
                    </a>
                @endforeach
            </nav>
        @endif
    </section>

    @if ($customizing)
        <p class="rounded-xl border border-dashed border-secondary-light px-4 py-3 text-sm text-secondary-medium dark:border-line-strong dark:text-ink-muted" role="note" data-test="desk-hint">
            {{ $canSave ? __('home.desk.customize_hint') : __('home.desk.cannot_save') }}
        </p>
    @endif

    {{-- The desk: the person's panels on twelve columns, each loading by itself. --}}
    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12" data-test="desk-grid">
        @foreach ($layout as $i => $entry)
            @php($panel = $entry['panel'])
            <section wire:key="desk-{{ $panel }}" @class(['flex min-w-0 flex-col gap-2', $spans[$entry['size']] ?? 'lg:col-span-12']) data-test="desk-panel-{{ $panel }}">
                @if ($customizing)
                    <div class="flex items-center justify-between gap-2 rounded-xl bg-secondary-soft/50 px-3 py-1.5 dark:bg-surface-2" data-test="desk-tools-{{ $panel }}">
                        <span class="flex min-w-0 items-center gap-2 text-sm font-bold text-secondary-dark dark:text-ink">
                            <flux:icon :name="\App\Services\Home\Desk::PANELS[$panel]['icon']" variant="mini" class="size-4 text-primary dark:text-brand-text" />
                            {{ __('home.desk.panels.'.$panel) }}
                            <span class="text-xs font-normal text-secondary-medium dark:text-ink-muted">· {{ __('home.desk.sizes.'.$entry['size']) }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-1">
                            @if ($i > 0)
                                <x-ui.button size="sm" tone="ghost" icon="arrow-up" wire:click="movePanel('{{ $panel }}', -1)" :aria-label="__('home.desk.move_up')" data-test="desk-up-{{ $panel }}" />
                            @endif
                            @if ($i < count($layout) - 1)
                                <x-ui.button size="sm" tone="ghost" icon="arrow-down" wire:click="movePanel('{{ $panel }}', 1)" :aria-label="__('home.desk.move_down')" data-test="desk-down-{{ $panel }}" />
                            @endif
                            <x-ui.button size="sm" tone="ghost" icon="arrows-pointing-out" wire:click="resizePanel('{{ $panel }}')" :aria-label="__('home.desk.resize')" data-test="desk-resize-{{ $panel }}" />
                            <x-ui.button size="sm" tone="ghost" icon="x-mark" wire:click="removePanel('{{ $panel }}')" :aria-label="__('home.desk.remove')" data-test="desk-remove-{{ $panel }}" />
                        </span>
                    </div>
                @endif

                @switch($panel)
                    @case('waiting')
                        <livewire:home-waiting :key="'panel-waiting'" />
                        @break
                    @case('liquidity')
                    @case('rates')
                    @case('funding')
                        <livewire:home-overview :panel="$panel" :key="'panel-'.$panel" />
                        @break
                    @case('recent')
                    @case('tracking')
                        <livewire:home-panels :panel="$panel" :key="'panel-'.$panel" />
                        @break
                    @case('projects')
                        <div class="flex flex-col gap-4">
                            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4" data-test="home-totals">
                                <x-ui.stat-tile :label="__('home.stat_projects')" :value="$stats['projects']" icon="folder" />
                                <x-ui.stat-tile :label="__('home.stat_cities')" :value="$stats['cities']" icon="map-pin" />
                                <x-ui.stat-tile :label="__('home.stat_usd')" :value="$stats['usd']" unit="USD" icon="banknotes" tone="good" />
                                <x-ui.stat-tile :label="__('home.stat_syp')" :value="$stats['syp']" unit="SYP" icon="banknotes" />
                            </div>

                            <x-ui.panel :title="__('home.active_projects')" :count="$projects->count()">
                                <x-slot:toolbar>
                                    <div class="w-full sm:w-56">
                                        <x-ui.form-select wire:model.live="city" :label="__('home.city')" :placeholder="__('home.all_cities')" data-test="city-filter">
                                            <option value="">{{ __('home.all_cities') }}</option>
                                            @foreach ($cities as $name)
                                                <option value="{{ $name }}">{{ $name }}</option>
                                            @endforeach
                                        </x-ui.form-select>
                                    </div>
                                </x-slot:toolbar>

                                <x-ui.scroll-table>
                                    <table class="fin-table" data-test="projects-table">
                                        <thead>
                                            <tr>
                                                <th>{{ __('home.project') }}</th>
                                                <th>{{ __('home.city') }}</th>
                                                <th class="fin-num">{{ __('home.balance_syp') }}</th>
                                                <th class="fin-num">{{ __('home.balance_usd') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($projects as $project)
                                                <tr wire:key="project-{{ $project->code }}">
                                                    <td class="font-medium text-secondary-dark dark:text-ink">{{ $project->name }}</td>
                                                    <td class="text-secondary-medium dark:text-ink-muted">{{ $project->city }}</td>
                                                    <td class="fin-num"><x-money :amount="$project->syp" currency="SYP" /></td>
                                                    <td class="fin-num">
                                                        <x-money :amount="$project->usd" currency="USD" />
                                                        @if ((float) $project->otherUsd !== 0.0)
                                                            <span class="block text-xs text-secondary-medium dark:text-ink-muted">{{ __('home.other_currency') }} <x-money :amount="$project->otherUsd" currency="USD" /></span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="4"><x-ui.empty-state icon="folder" :heading="__('home.no_projects')" /></td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </x-ui.scroll-table>
                            </x-ui.panel>
                        </div>
                        @break
                @endswitch
            </section>
        @endforeach

        @if ($layout === [])
            <div class="lg:col-span-12">
                <x-ui.empty-state icon="squares-2x2" :heading="__('home.desk.empty')" :body="__('home.desk.empty_hint')" data-test="desk-empty" />
            </div>
        @endif

        {{-- While arranging: the panels not on the desk yet, to add. --}}
        @if ($customizing && $more !== [])
            <div class="flex flex-col gap-3 rounded-2xl border-2 border-dashed border-secondary-soft p-5 lg:col-span-12 dark:border-line" data-test="desk-add">
                <p class="text-sm font-bold text-secondary-medium dark:text-ink-muted">{{ trans_choice('home.desk.more', count($more), ['count' => count($more)]) }}</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($more as $panel)
                        <x-ui.button size="sm" :icon="\App\Services\Home\Desk::PANELS[$panel]['icon']" wire:click="addPanel('{{ $panel }}')" wire:key="add-{{ $panel }}" data-test="desk-add-{{ $panel }}">{{ __('home.desk.panels.'.$panel) }}</x-ui.button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
