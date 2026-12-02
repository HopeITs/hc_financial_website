{{-- While a desk panel loads: one quiet line, so the desk does not jump much when it arrives. The outer div is the root tag Livewire needs: a placeholder must not start with @if. --}}
<div data-test="home-panel-placeholder">
    @if ($panel === 'headline')
        <p class="h-7 w-2/3 animate-pulse rounded-md bg-secondary-soft/60 dark:bg-surface-2" role="status" aria-label="{{ __('home.desk.loading') }}" data-test="home-headline-loading"></p>
    @else
        <div class="flex min-h-24 items-center gap-2.5 rounded-2xl border border-secondary-soft bg-white px-5 text-sm text-secondary-medium shadow-card dark:border-line dark:bg-surface-1 dark:text-ink-muted" role="status" data-test="home-panel-loading">
            <x-ui.loader class="text-lg" />
            {{ __('home.desk.loading') }}
        </div>
    @endif
</div>
