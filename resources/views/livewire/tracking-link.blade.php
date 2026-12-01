<div data-test="tracking-link">
    @if ($linked)
        <x-ui.panel :title="__('tracking.link_title')" :subtitle="__('tracking.link_hint', ['id' => $contract->tracking_agreement_id])">
            @if ($canRefresh)
                <x-slot:toolbar>
                    <x-ui.button size="sm" icon="arrow-path" wire:click="refreshFromTracking" wire:confirm="{{ __('tracking.refresh_confirm') }}" data-test="tracking-refresh">{{ __('tracking.refresh') }}</x-ui.button>
                </x-slot:toolbar>
            @endif

            <div class="flex flex-col gap-3 p-4">
                @if ($notice)
                    <div class="rounded-lg border border-status-good bg-status-good-soft px-4 py-2 text-sm text-status-good" role="status" data-test="tracking-notice">{{ $notice }}</div>
                @endif
                @if ($problems !== [])
                    <div class="rounded-lg border border-status-warn px-4 py-2 text-sm text-status-warn" role="alert" data-test="tracking-link-problems">
                        @foreach ($problems as $problem)
                            <p>{{ $problem }}</p>
                        @endforeach
                    </div>
                @endif

                @if (! $available)
                    <p class="text-sm text-status-warn">{{ __('tracking.unavailable') }}</p>
                @else
                    <h3 class="text-sm font-semibold">{{ __('tracking.transfers_title') }}</h3>
                    <x-ui.scroll-table :paginate="false">
                        <table class="fin-table" data-test="tracking-transfers">
                            <thead>
                                <tr>
                                    <th>{{ __('tracking.scheduled') }}</th>
                                    <th>{{ __('tracking.sent') }}</th>
                                    <th>{{ __('tracking.arrived') }}</th>
                                    <th class="fin-num">{{ __('tracking.amount_sent') }}</th>
                                    <th class="fin-num">{{ __('tracking.amount_received') }}</th>
                                    <th>{{ __('tracking.status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($transfers as $transfer)
                                    <tr>
                                        <td dir="ltr">{{ $transfer['scheduled'] ?? '—' }}</td>
                                        <td dir="ltr">{{ $transfer['sent'] ?? '—' }}</td>
                                        <td dir="ltr">{{ $transfer['arrived'] ?? $transfer['received_on'] ?? '—' }}</td>
                                        <td class="fin-num"><x-money :amount="$transfer['amount']" :currency="$transfer['currency']" /></td>
                                        <td class="fin-num">@if ($transfer['received'] !== null)<x-money :amount="$transfer['received']" :currency="$transfer['received_currency']" />@else — @endif</td>
                                        <td>{{ $transfer['status'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="fin-empty">{{ __('tracking.no_transfers') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </x-ui.scroll-table>
                @endif
            </div>
        </x-ui.panel>
    @endif
</div>
