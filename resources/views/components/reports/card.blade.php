@props(['slug', 'report', 'testPrefix' => 'report'])

{{-- One report on the reports page: its link, its one-line description and a star that keeps it among the favourites. --}}
<div class="relative h-full">
    <a href="{{ $report['url'] }}" wire:navigate class="flex h-full items-start gap-3 rounded-xl border border-secondary-soft bg-white py-3 ps-4 pe-12 shadow-card hover:border-primary/40 hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-primary dark:border-transparent dark:bg-surface-1 dark:shadow-raised dark:hover:bg-white/[0.04]" data-test="{{ $testPrefix }}-{{ $slug }}">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-secondary-soft text-primary dark:bg-surface-2 dark:text-brand-text" aria-hidden="true">
            <flux:icon :name="$report['icon']" variant="mini" class="size-5" />
        </span>
        <span class="flex min-w-0 flex-col gap-1">
            <span class="text-sm font-semibold text-secondary-dark dark:text-ink">{{ __('navigation.screens.'.$slug) }}</span>
            @if (\Illuminate\Support\Facades\Lang::has('navigation.descriptions.'.$slug))
                <span class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('navigation.descriptions.'.$slug) }}</span>
            @endif
        </span>
    </a>
    <x-ui.button
        tone="ghost"
        size="sm"
        square
        type="button"
        class="absolute! end-2 top-2"
        x-on:click="pin({{ \Illuminate\Support\Js::from($slug) }})"
        x-bind:aria-pressed="isFavourite({{ \Illuminate\Support\Js::from($slug) }}) ? 'true' : 'false'"
        :aria-label="__('reports_home.pin', ['report' => __('navigation.screens.'.$slug)])"
        :tooltip="__('reports_home.pin_tip')"
        data-test="pin-{{ $slug }}"
    >
        <flux:icon name="star" variant="outline" class="size-4 text-secondary-light" x-show="! isFavourite({{ \Illuminate\Support\Js::from($slug) }})" />
        <flux:icon name="star" variant="solid" class="size-4 text-status-warn" x-show="isFavourite({{ \Illuminate\Support\Js::from($slug) }})" x-cloak />
    </x-ui.button>
</div>
