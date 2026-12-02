<div>
    <x-ui.panel :title="__('home.desk.panels.tracking')" :subtitle="__('home.desk.tracking_hint')" :count="count($rows)" data-test="home-tracking">
        <x-slot:toolbar>
            <x-ui.button tone="ghost" size="sm" :href="route(\App\Support\Navigation::routeName('contracts'))" wire:navigate icon-trailing="chevron-right">{{ __('home.overview.open') }}</x-ui.button>
        </x-slot:toolbar>

        @if (! $available)
            <p class="px-4 py-4 text-sm text-status-warn">{{ __('tracking.unavailable') }}</p>
        @else
            <ul role="list" class="divide-y divide-secondary-soft dark:divide-line">
                @forelse ($rows as $row)
                    <li wire:key="transfer-{{ $row['contract_id'] }}-{{ $loop->index }}">
                        <a href="{{ route('funding.agreements.show', ['contract' => $row['contract_id']]) }}" wire:navigate class="flex items-center justify-between gap-4 px-4 py-3 hover:bg-surface-2 dark:hover:bg-white/[0.04]">
                            <span class="flex min-w-0 flex-col">
                                <span class="text-sm font-semibold text-secondary-dark dark:text-ink" dir="ltr">{{ $row['number'] }}</span>
                                <span class="truncate text-xs text-secondary-medium dark:text-ink-muted">{{ $row['title'] }}</span>
                            </span>
                            <span class="flex shrink-0 flex-col items-end gap-1">
                                <x-money :amount="$row['amount']" :currency="$row['currency']" class="text-sm font-semibold" />
                                @if ($row['scheduled'] !== null && $row['scheduled'] < $today && $row['sent'] === null)
                                    <flux:badge size="sm" color="red">{{ __('home.desk.transfer_late', ['date' => $row['scheduled']]) }}</flux:badge>
                                @elseif ($row['sent'] !== null)
                                    <flux:badge size="sm" color="sky">{{ __('home.desk.transfer_sent', ['date' => $row['sent']]) }}</flux:badge>
                                @else
                                    <span class="text-xs tabular-nums text-secondary-medium dark:text-ink-muted" dir="ltr">{{ $row['scheduled'] ?? '—' }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-6"><x-ui.empty-state icon="arrows-right-left" :heading="__('home.desk.tracking_empty')" /></li>
                @endforelse
            </ul>
        @endif
    </x-ui.panel>
</div>
