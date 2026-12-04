<div class="flex flex-col gap-3" data-test="tracking-import">
    @if ($canCreate)
        <div>
            <x-ui.button icon="arrow-down-tray" wire:click="toggle" data-test="tracking-toggle">{{ $open ? __('tracking.close') : __('tracking.open') }}</x-ui.button>
        </div>
    @endif

    @if ($open)
        <x-ui.panel :title="__('tracking.title')" :subtitle="__('tracking.intro')" class="p-0">
            <div class="flex flex-col gap-4 p-4">
                @if (! $available)
                    <p class="text-sm text-status-warn" data-test="tracking-unavailable">{{ __('tracking.unavailable') }}</p>
                @else
                    @if ($notice !== '' && $problems === [])
                        <p class="rounded-lg border border-status-good bg-status-good-soft px-4 py-2 text-sm text-status-good" role="status" data-test="tracking-notice">{{ $notice }}</p>
                    @endif
                    @if ($problems !== [])
                        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="tracking-problems">
                            @foreach ($problems as $problem)
                                <p>{{ $problem }}</p>
                            @endforeach
                        </div>
                    @endif

                    <div class="max-w-md">
                        <x-ui.form-input type="search" wire:model.live.debounce.300ms="search" :label="__('tracking.search')" data-test="tracking-search" />
                    </div>

                    <x-ui.scroll-table :paginate="false">
                        <table class="fin-table" data-test="tracking-table">
                            <thead>
                                <tr>
                                    <th>{{ __('tracking.agreement') }}</th>
                                    <th>{{ __('tracking.tracking_donor') }}</th>
                                    <th>{{ __('tracking.period') }}</th>
                                    <th class="fin-num">{{ __('tracking.budget') }}</th>
                                    <th>{{ __('tracking.donor_here') }}</th>
                                    <th>{{ __('tracking.fixed_rate') }}</th>
                                    <th>{{ __('tracking.archive') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($agreements as $agreement)
                                    <tr wire:key="tracking-{{ $agreement['id'] }}" data-test="tracking-row-{{ $agreement['id'] }}">
                                        <td>
                                            <div class="font-medium">{{ $agreement['title'] }}</div>
                                            <div class="text-xs text-ink-muted" dir="ltr">{{ $agreement['internal_number'] !== '' ? $agreement['internal_number'] : '—' }}@if ($agreement['external_number'] !== '') · {{ $agreement['external_number'] }}@endif</div>
                                            <div class="text-xs text-ink-muted">{{ $agreement['status'] }} · {{ trans_choice('tracking.instalments', $agreement['instalments'], ['count' => $agreement['instalments']]) }}</div>
                                        </td>
                                        <td>{{ $agreement['donor'] }}</td>
                                        <td dir="ltr" class="text-xs">{{ $agreement['starts'] ?? '—' }} – {{ $agreement['ends'] ?? '—' }}</td>
                                        <td class="fin-num"><x-money :amount="$agreement['budget']" :currency="$agreement['currency']" /></td>
                                        @if ($agreement['contract_id'] !== null)
                                            <td colspan="4">
                                                <a href="{{ route('funding.agreements.show', ['contract' => $agreement['contract_id']]) }}" wire:navigate class="text-sm font-medium underline" data-test="tracking-linked-{{ $agreement['id'] }}">{{ __('tracking.linked_to', ['number' => $agreement['contract_number']]) }}</a>
                                                @if ($canEdit)
                                                    <x-ui.button size="sm" tone="ghost" icon="link-slash" class="ms-2" wire:click="unlink({{ $agreement['contract_id'] }})" wire:confirm="{{ __('tracking.unlink_confirm') }}" data-test="tracking-unlink-{{ $agreement['id'] }}">{{ __('tracking.unlink') }}</x-ui.button>
                                                @endif
                                            </td>
                                        @else
                                            <td class="min-w-48">
                                                <x-ui.form-select bare searchable wire:model.live="donorFor.{{ $agreement['id'] }}" :label="__('tracking.donor_here')" :placeholder="__('tracking.choose_donor_short')" data-test="tracking-donor-{{ $agreement['id'] }}">
                                                    @foreach ($donors as $donor)
                                                        <option value="{{ $donor->id }}">{{ $donor->code }} · {{ $donor->localizedName() }}</option>
                                                    @endforeach
                                                </x-ui.form-select>
                                            </td>
                                            <td class="min-w-28">
                                                @if ($agreement['currency'] !== 'USD')
                                                    <x-ui.form-input wire:model="rateFor.{{ $agreement['id'] }}" inputmode="decimal" dir="ltr" :label="__('tracking.fixed_rate')" data-test="tracking-rate-{{ $agreement['id'] }}" />
                                                @else
                                                    <span class="text-ink-muted">—</span>
                                                @endif
                                            </td>
                                            <td><flux:checkbox wire:model="archiveFor.{{ $agreement['id'] }}" :label="__('tracking.archive_short')" /></td>
                                            <td>
                                                <x-ui.button size="sm" tone="primary" wire:click="import({{ $agreement['id'] }})" wire:confirm="{{ __('tracking.import_confirm') }}" data-test="tracking-import-{{ $agreement['id'] }}">{{ __('tracking.import') }}</x-ui.button>
                                                {{-- Already entered here: link it instead of importing it again (2026-12-04). --}}
                                                @if ($canEdit && $unlinked->isNotEmpty())
                                                    <div class="mt-2 flex min-w-56 items-end gap-2">
                                                        <x-ui.form-select bare searchable wire:model="linkFor.{{ $agreement['id'] }}" :label="__('tracking.link_existing')" :placeholder="__('tracking.link_existing')" data-test="tracking-attach-to-{{ $agreement['id'] }}">
                                                            @foreach ($unlinked as $contract)
                                                                <option value="{{ $contract->id }}">{{ $contract->number }} · {{ $contract->title }}</option>
                                                            @endforeach
                                                        </x-ui.form-select>
                                                        <x-ui.button size="sm" icon="link" wire:click="link({{ $agreement['id'] }})" data-test="tracking-attach-{{ $agreement['id'] }}">{{ __('tracking.link') }}</x-ui.button>
                                                    </div>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="fin-empty">{{ __('tracking.none') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </x-ui.scroll-table>
                @endif
            </div>
        </x-ui.panel>
    @endif
</div>
