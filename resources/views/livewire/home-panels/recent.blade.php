<div>
    <x-ui.panel :title="__('home.desk.panels.recent')" :subtitle="__('home.desk.recent_hint')" :count="count($vouchers)" data-test="home-recent">
        <x-slot:toolbar>
            <x-ui.button tone="ghost" size="sm" :href="route(\App\Support\Navigation::routeName('vouchers'))" wire:navigate icon-trailing="chevron-right">{{ __('home.overview.open') }}</x-ui.button>
        </x-slot:toolbar>

        <ul role="list" class="divide-y divide-secondary-soft dark:divide-line">
            @forelse ($vouchers as $voucher)
                <li wire:key="recent-{{ $voucher->id }}">
                    <a href="{{ route(\App\Support\Navigation::routeName('vouchers'), ['voucher' => $voucher->id]) }}" wire:navigate class="flex items-center justify-between gap-4 px-4 py-3 hover:bg-surface-2 dark:hover:bg-white/[0.04]">
                        <span class="flex min-w-0 flex-col">
                            <span class="text-sm font-semibold text-secondary-dark dark:text-ink" dir="ltr">{{ $voucher->id }}</span>
                            <span class="truncate text-xs text-secondary-medium dark:text-ink-muted">{{ $voucher->description ?: $voucher->type->label() }}</span>
                        </span>
                        <span class="flex shrink-0 flex-col items-end gap-1">
                            <flux:badge size="sm" :color="match ($voucher->status) { \App\Enums\VoucherStatus::Approved => 'green', \App\Enums\VoucherStatus::PendingApproval => 'amber', default => 'zinc' }">{{ $voucher->status->label() }}</flux:badge>
                            <span class="text-xs tabular-nums text-secondary-medium dark:text-ink-muted" dir="ltr">{{ $voucher->date->format('d/m/Y') }}</span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-6"><x-ui.empty-state icon="document-text" :heading="__('home.desk.recent_empty')" /></li>
            @endforelse
        </ul>
    </x-ui.panel>
</div>
