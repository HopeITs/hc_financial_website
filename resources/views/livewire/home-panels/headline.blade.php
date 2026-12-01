<p class="max-w-3xl text-base text-secondary-medium sm:text-lg dark:text-ink-muted" data-test="home-headline">
    @if ($parts === [])
        <span class="me-2 inline-block size-2.5 rounded-full bg-status-good align-middle ring-4 ring-status-good-soft" aria-hidden="true"></span>{{ __('home.desk.all_clear') }}
    @else
        <span class="me-2 inline-block size-2.5 rounded-full bg-primary align-middle ring-4 ring-status-critical-soft" aria-hidden="true"></span>{{ __('home.desk.needs_intro') }}
        <span class="font-semibold text-secondary-dark dark:text-ink">{{ implode('، ', $parts) }}</span>.
    @endif
</p>
