@php
    // The width each panel size takes on the desk's twelve columns (one column on phones).
    $spans = [
        'third' => 'lg:col-span-6 2xl:col-span-4',
        'half' => 'lg:col-span-6',
        'two_thirds' => 'lg:col-span-12 2xl:col-span-8',
        'full' => 'lg:col-span-12',
    ];
    $pagePrefix = \App\Services\Home\Desk::PAGE;
    $panelTitle = fn (string $panel): string => str_starts_with($panel, $pagePrefix) ? __('navigation.screens.'.substr($panel, strlen($pagePrefix))) : __('home.desk.panels.'.$panel);
    $panelIcon = fn (string $panel): string => \App\Services\Home\Desk::PANELS[$panel]['icon'] ?? 'squares-2x2';
    $sizeNames = collect(\App\Services\Home\Desk::SIZES)->mapWithKeys(fn (string $size): array => [$size => __('home.desk.sizes.'.$size)])->all();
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
            <x-ui.button size="sm" icon="plus" wire:click="openAdd" data-test="desk-open-add">{{ __('home.desk.add') }}</x-ui.button>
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

    {{--
        The desk: the person's panels on twelve columns, each loading by itself. Each panel is handled directly, like a
        window: its controls show when the pointer is over it (always on touch screens): the grip drags it, "−" folds it
        into a tile, the square enlarges it to the full width and back, "⋯" holds the rest, and its corner resizes it.
        A link of the top menu dropped here becomes a page card.
    --}}
    <div
        x-data="{ over: false }"
        x-on:dragover="if ($event.dataTransfer.types.includes('text/uri-list')) { $event.preventDefault(); over = true }"
        x-on:dragleave.self="over = false"
        x-on:drop="if ($event.dataTransfer.types.includes('text/uri-list')) { $event.preventDefault(); over = false; $wire.addPageFromUrl($event.dataTransfer.getData('text/uri-list')) }"
        x-bind:class="over ? 'outline-2 outline-dashed outline-offset-8 outline-primary rounded-2xl' : ''"
        class="grid grid-cols-1 items-start gap-x-5 gap-y-8 lg:grid-cols-12"
        wire:sort="sortPanels"
        data-desk-grid
        data-test="desk-grid"
    >
        @foreach ($layout as $i => $entry)
            @php($panel = $entry['panel'])
            <section
                wire:key="desk-{{ $panel }}"
                wire:sort:item="{{ $panel }}"
                x-data="deskResize({{ \Illuminate\Support\Js::from($panel) }}, {{ \Illuminate\Support\Js::from($entry['size']) }})"
                x-bind:class="resizing ? 'rounded-2xl ring-2 ring-primary ring-offset-4 dark:ring-offset-surface-0' : ''"
                @class(['group relative flex min-w-0 flex-col', $spans[$entry['size']] ?? 'lg:col-span-12'])
                data-test="desk-panel-{{ $panel }}"
            >
                {{-- The panel's controls, on its top edge. --}}
                <div class="absolute -top-4 end-4 z-20 flex items-center gap-0.5 rounded-full border border-secondary-soft bg-white px-1 py-0.5 opacity-0 shadow-card transition-opacity group-hover:opacity-100 group-focus-within:opacity-100 pointer-coarse:opacity-100 dark:border-line dark:bg-surface-2" data-test="desk-tools-{{ $panel }}">
                    @if ($entry['pinned'])
                        <flux:icon name="bookmark" variant="micro" class="mx-1 size-3.5 text-primary dark:text-brand-text" :title="__('home.desk.pinned')" />
                    @endif
                    <x-ui.button size="xs" tone="ghost" icon="bars-3" wire:sort:handle class="cursor-grab rounded-full! active:cursor-grabbing" :aria-label="__('home.desk.drag')" :tooltip="__('home.desk.drag')" data-test="desk-drag-{{ $panel }}" />
                    <x-ui.button size="xs" tone="ghost" icon="minus" wire:click="toggleFold('{{ $panel }}')" class="rounded-full!" :aria-label="__('home.desk.fold')" :tooltip="__('home.desk.fold')" data-test="desk-fold-{{ $panel }}" />
                    <x-ui.button size="xs" tone="ghost" :icon="$entry['size'] === 'full' ? 'arrows-pointing-in' : 'stop'" wire:click="toggleWide('{{ $panel }}')" class="rounded-full!" :aria-label="$entry['size'] === 'full' ? __('home.desk.narrow') : __('home.desk.wide')" :tooltip="$entry['size'] === 'full' ? __('home.desk.narrow') : __('home.desk.wide')" data-test="desk-wide-{{ $panel }}" />
                    <flux:dropdown position="bottom" align="end">
                        <x-ui.button size="xs" tone="ghost" icon="ellipsis-horizontal" class="rounded-full!" :aria-label="__('home.desk.more_actions')" data-test="desk-menu-{{ $panel }}" />
                        <flux:menu>
                            <flux:menu.heading>{{ __('home.desk.size') }}</flux:menu.heading>
                            @foreach ($sizeNames as $size => $sizeName)
                                <flux:menu.item wire:click="setSize('{{ $panel }}', '{{ $size }}')" :icon="$entry['size'] === $size ? 'check' : 'minus'" data-test="desk-size-{{ $panel }}-{{ $size }}">{{ $sizeName }}</flux:menu.item>
                            @endforeach
                            <flux:menu.separator />
                            <flux:menu.item wire:click="togglePin('{{ $panel }}')" :icon="$entry['pinned'] ? 'bookmark-slash' : 'bookmark'" data-test="desk-pin-{{ $panel }}">{{ $entry['pinned'] ? __('home.desk.unpin') : __('home.desk.pin') }}</flux:menu.item>
                            @if ($i > 0)
                                <flux:menu.item wire:click="movePanel('{{ $panel }}', -1)" icon="arrow-up" data-test="desk-up-{{ $panel }}">{{ __('home.desk.move_up') }}</flux:menu.item>
                            @endif
                            @if ($i < count($layout) - 1)
                                <flux:menu.item wire:click="movePanel('{{ $panel }}', 1)" icon="arrow-down" data-test="desk-down-{{ $panel }}">{{ __('home.desk.move_down') }}</flux:menu.item>
                            @endif
                            <flux:menu.separator />
                            <flux:menu.item wire:click="removePanel('{{ $panel }}')" icon="x-mark" variant="danger" data-test="desk-remove-{{ $panel }}">{{ __('home.desk.remove') }}</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                </div>

                @if (str_starts_with($panel, $pagePrefix))
                    @php($screen = substr($panel, strlen($pagePrefix)))
                    <a href="{{ route(\App\Support\Navigation::routeName($screen)) }}" wire:navigate class="group/card flex h-full min-h-28 flex-col justify-between gap-3 rounded-2xl border border-secondary-soft bg-white p-5 shadow-card transition-shadow hover:shadow-card-hover focus-visible:outline-2 focus-visible:outline-primary dark:border-line dark:bg-surface-1 dark:shadow-raised" data-test="desk-page-card-{{ $screen }}">
                        <span class="flex items-start justify-between gap-3">
                            <span class="flex min-w-0 flex-col gap-1">
                                <span class="text-xs font-bold uppercase tracking-widest text-secondary-light rtl:tracking-normal dark:text-ink-faint">{{ __('navigation.groups.'.(\App\Support\Navigation::groupOf($screen) ?? 'home')) }}</span>
                                <span class="text-base font-extrabold text-secondary-dark dark:text-ink">{{ __('navigation.screens.'.$screen) }}</span>
                            </span>
                            <flux:icon name="arrow-up-right" variant="mini" class="size-5 shrink-0 text-primary transition-transform group-hover/card:-translate-y-0.5 group-hover/card:translate-x-0.5 rtl:-scale-x-100 dark:text-brand-text" />
                        </span>
                        @if (\Illuminate\Support\Facades\Lang::has('navigation.descriptions.'.$screen))
                            <span class="line-clamp-2 text-sm text-secondary-medium dark:text-ink-muted">{{ __('navigation.descriptions.'.$screen) }}</span>
                        @endif
                    </a>
                @else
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
                @endif

                {{-- The corner: drag it to resize the panel (wide screens only; the desk is one column on phones). --}}
                <span
                    x-on:pointerdown="start($event)"
                    class="absolute -bottom-2 -end-2 z-20 hidden size-5 cursor-ew-resize items-center justify-center rounded-full border border-secondary-soft bg-white text-secondary-medium opacity-0 shadow-card transition-opacity group-hover:opacity-100 lg:flex dark:border-line dark:bg-surface-2 dark:text-ink-muted"
                    title="{{ __('home.desk.resize') }}"
                    aria-hidden="true"
                    data-test="desk-corner-{{ $panel }}"
                >
                    <flux:icon name="chevron-up-down" variant="micro" class="size-3 rotate-90" />
                </span>
                <span x-show="resizing" x-cloak x-text="{{ \Illuminate\Support\Js::from($sizeNames) }}[preview]" class="absolute top-3 start-1/2 z-30 -translate-x-1/2 rounded-full bg-secondary-dark px-3 py-1 text-xs font-bold text-white rtl:translate-x-1/2 dark:bg-ink dark:text-surface-0"></span>
            </section>
        @endforeach

        {{-- Add to the desk: always the last cell. --}}
        <div class="flex min-h-28 items-center justify-center rounded-2xl border-2 border-dashed border-secondary-soft lg:col-span-6 2xl:col-span-4 dark:border-line" data-test="desk-add-tile">
            <x-ui.button tone="ghost" icon="plus" wire:click="openAdd" data-test="desk-add-tile-button">{{ __('home.desk.add') }}</x-ui.button>
        </div>
    </div>

    {{-- Folded panels: small tiles at the end of the desk; one click opens a panel again. --}}
    @if ($folded !== [])
        <section class="flex flex-col gap-2" data-test="desk-folded">
            <h2 class="text-xs font-extrabold uppercase tracking-widest text-secondary-medium rtl:text-sm rtl:tracking-normal dark:text-ink-muted">{{ __('home.desk.folded_title') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach ($folded as $entry)
                    <x-ui.button :icon="$panelIcon($entry['panel'])" icon-trailing="chevron-double-up" wire:click="toggleFold('{{ $entry['panel'] }}')" wire:key="folded-{{ $entry['panel'] }}" :tooltip="__('home.desk.unfold')" data-test="desk-unfold-{{ $entry['panel'] }}">{{ $panelTitle($entry['panel']) }}</x-ui.button>
                @endforeach
            </div>
        </section>
    @endif

    {{-- The "Add to my desk" window: panels, ready layouts, pages, and back to the role's layout. --}}
    <x-ui.modal wire:model.self="adding" size="lg" :title="__('home.desk.add_title')" :description="$canSave ? __('home.desk.add_hint') : __('home.desk.cannot_save')" close="closeAdd" data-test="desk-add-window">
        <div class="flex flex-col gap-6">
            <div class="flex flex-col gap-2" data-test="desk-add">
                <h3 class="text-xs font-extrabold uppercase tracking-widest text-secondary-medium rtl:text-sm rtl:tracking-normal dark:text-ink-muted">{{ __('home.desk.panels_title') }}</h3>
                @if ($more === [])
                    <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('home.desk.all_panels_on') }}</p>
                @else
                    <div class="flex flex-wrap gap-2">
                        @foreach ($more as $panel)
                            <x-ui.button size="sm" :icon="$panelIcon($panel)" wire:click="addPanel('{{ $panel }}')" wire:key="add-{{ $panel }}" data-test="desk-add-{{ $panel }}">{{ $panelTitle($panel) }}</x-ui.button>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($ready !== [])
                <div class="flex flex-col gap-2" data-test="desk-ready">
                    <h3 class="text-xs font-extrabold uppercase tracking-widest text-secondary-medium rtl:text-sm rtl:tracking-normal dark:text-ink-muted">{{ __('home.desk.ready_title') }}</h3>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($ready as $key)
                            <div wire:key="ready-{{ $key }}" class="flex flex-col items-start gap-2 rounded-xl border border-secondary-soft px-4 py-3 dark:border-line">
                                <span class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('home.desk.ready_hint.'.$key) }}</span>
                                <x-ui.button size="sm" icon="squares-plus" wire:click="applyLayout('{{ $key }}')" data-test="desk-ready-{{ $key }}">{{ __('home.desk.ready.'.$key) }}</x-ui.button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($morePages !== [])
                <div class="flex flex-col gap-2" data-test="desk-pages">
                    <h3 class="text-xs font-extrabold uppercase tracking-widest text-secondary-medium rtl:text-sm rtl:tracking-normal dark:text-ink-muted">{{ __('home.desk.pages_title') }}</h3>
                    <p class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('home.desk.pages_hint') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($morePages as $group => $screens)
                            <div class="flex flex-col gap-1.5" wire:key="pages-{{ $group }}">
                                <span class="text-xs font-bold text-secondary-dark dark:text-ink">{{ __('navigation.groups.'.$group) }}</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($screens as $screen)
                                        <x-ui.button size="xs" icon="plus" wire:click="addPage('{{ $screen }}')" wire:key="page-{{ $screen }}" data-test="desk-page-{{ $screen }}">{{ __('navigation.screens.'.$screen) }}</x-ui.button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="border-t border-secondary-soft pt-4 dark:border-line">
                <x-ui.button size="sm" tone="ghost" icon="arrow-uturn-left" wire:click="resetDesk" wire:confirm="{{ __('home.desk.reset_confirm') }}" data-test="desk-reset">{{ __('home.desk.reset') }}</x-ui.button>
            </div>
        </div>
    </x-ui.modal>

    {{-- Undo for the last change, for a few seconds. --}}
    @if ($undo !== null)
        <div
            wire:key="desk-undo-{{ md5($undo['message']) }}"
            x-data
            x-init="setTimeout(() => $wire.forgetUndo(), 8000)"
            class="fixed inset-x-4 bottom-5 z-40 mx-auto flex w-fit max-w-full items-center gap-3 rounded-2xl border border-secondary-soft bg-white py-2.5 ps-5 pe-2 text-sm font-semibold text-secondary-dark shadow-card-hover dark:border-line dark:bg-surface-2 dark:text-ink"
            role="status"
            aria-live="polite"
            data-test="desk-undo"
        >
            <span class="min-w-0">{{ $undo['message'] }}</span>
            <x-ui.button size="sm" icon="arrow-uturn-left" wire:click="undoChange" data-test="desk-undo-button">{{ __('home.desk.undo') }}</x-ui.button>
            <x-ui.button size="sm" tone="ghost" icon="x-mark" wire:click="forgetUndo" :aria-label="__('home.desk.close')" />
        </div>
    @endif
</div>
