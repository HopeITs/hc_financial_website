<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="balances">
    <x-ui.page-header :title="__('navigation.screens.rbalances')" :subtitle="__('balances.intro')" />

    <div class="flex flex-wrap items-end gap-3">
        <x-ui.form-input type="date" wire:model.live="date" :label="__('balances.as_at')" data-test="balances-date" />
        @if ($tab === 'projects')
            <div class="min-w-48 flex-1">
                <x-ui.form-input type="search" wire:model.live.debounce.300ms="search" :label="__('balances.search')" data-test="balances-search" />
            </div>
        @endif
    </div>

    <x-ui.view-toggle wire-model="tab" :active="$tab" :options="$tabs" :label="__('balances.tabs')" class="max-w-full overflow-x-auto" />

    @if ($tab === 'projects')
        <x-ui.panel :title="__('balances.tab_projects')" :subtitle="__('balances.projects_hint')">
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="balances-projects">
                    <thead>
                        <tr>
                            <th>{{ __('balances.project') }}</th>
                            <th>{{ __('balances.donor') }}</th>
                            <th class="fin-num">{{ __('balances.income') }}</th>
                            <th class="fin-num">{{ __('balances.expenses') }}</th>
                            <th class="fin-num">{{ __('balances.balance_usd') }}</th>
                            <th class="fin-num">{{ __('balances.balance_donor') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($projects as $row)
                            <tr wire:key="project-{{ md5($row['code']) }}" data-test="balance-project">
                                <td>
                                    <span class="font-medium" dir="ltr">{{ $row['code'] }}</span> · {{ $row['name'] }}
                                    @if ($row['general'])
                                        <flux:badge size="sm" color="zinc">{{ __('balances.general') }}</flux:badge>
                                    @endif
                                </td>
                                <td>{{ $row['donor'] !== '' ? $row['donor'] : '—' }}</td>
                                <td class="fin-num"><x-money :amount="$row['income']" /></td>
                                <td class="fin-num"><x-money :amount="$row['expenses']" /></td>
                                <td class="fin-num font-semibold"><x-money :amount="$row['balance']" /></td>
                                <td class="fin-num"><x-money :amount="$row['balance_donor']" :currency="$row['currency']" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-ui.empty-state icon="folder" :heading="__('balances.none')" /></td></tr>
                        @endforelse
                    </tbody>
                    @if ($projects !== [])
                        <tfoot>
                            <tr class="font-semibold">
                                <td colspan="4">{{ __('balances.total') }}</td>
                                <td class="fin-num" dir="ltr">{{ $projectsTotal }} USD</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </x-ui.scroll-table>
        </x-ui.panel>
    @endif

    @if ($tab === 'instalments')
        <x-ui.panel :title="__('balances.tab_instalments')" :subtitle="__('balances.instalments_hint')">
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="balances-instalments">
                    <thead>
                        <tr>
                            <th>{{ __('balances.donor') }}</th>
                            <th class="fin-num">{{ __('balances.loans') }}</th>
                            <th class="fin-num">{{ __('balances.owed_syp') }}</th>
                            <th class="fin-num">{{ __('balances.owed_usd') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($instalments as $row)
                            <tr wire:key="donor-{{ md5($row['donor']) }}" data-test="balance-donor">
                                <td class="font-medium">{{ $row['donor'] }}</td>
                                <td class="fin-num">{{ $row['loans'] }}</td>
                                <td class="fin-num"><x-money :amount="$row['owed_syp']" currency="SYP" /></td>
                                <td class="fin-num"><x-money :amount="$row['owed_usd']" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-ui.empty-state icon="banknotes" :heading="__('balances.none')" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.scroll-table>
        </x-ui.panel>
    @endif

    @if ($tab === 'funds')
        <x-ui.panel :title="__('balances.tab_funds')" :subtitle="__('balances.funds_hint')">
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="balances-funds">
                    <thead>
                        <tr>
                            <th>{{ __('balances.donor') }}</th>
                            <th>{{ __('balances.city') }}</th>
                            <th class="fin-num">{{ __('balances.cash_syp') }}</th>
                            <th class="fin-num">{{ __('balances.cash_usd') }}</th>
                            <th class="fin-num">{{ __('balances.value_today') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($funds as $row)
                            <tr wire:key="fund-{{ md5($row['funder'].'|'.$row['city']) }}" data-test="balance-fund">
                                <td class="font-medium">{{ $row['funder'] }}</td>
                                <td>{{ $row['city'] !== '' ? $row['city'] : '—' }}</td>
                                <td class="fin-num"><x-money :amount="$row['syp']" currency="SYP" /></td>
                                <td class="fin-num"><x-money :amount="$row['usd']" /></td>
                                <td class="fin-num font-semibold">@if ($row['value_usd'] !== null)<x-money :amount="$row['value_usd']" />@else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-ui.empty-state icon="banknotes" :heading="__('balances.none')" /></td></tr>
                        @endforelse
                    </tbody>
                    @if ($funds !== [])
                        <tfoot>
                            <tr class="font-semibold">
                                <td colspan="4">{{ __('balances.total') }}</td>
                                <td class="fin-num" dir="ltr">{{ $fundsTotal }} USD</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </x-ui.scroll-table>
        </x-ui.panel>
    @endif

    @if ($tab === 'cash' && $cash !== null)
        @if ($cash['missing_rates'] !== [])
            <p class="text-sm text-status-warn">{{ __('treasury.position_missing_rates', ['currencies' => implode(', ', $cash['missing_rates'])]) }}</p>
        @endif

        @forelse ($cash['groups'] as $group)
            <x-ui.panel :title="match (true) { $group['key'] === 'banks' => __('treasury.group_banks'), $group['key'] === 'company' => __('treasury.group_company'), default => __('treasury.group_city', ['city' => substr($group['key'], 5)]) }" wire:key="cash-{{ md5($group['key']) }}">
                <div class="fin-table-wrap">
                    <table class="fin-table" data-test="balances-cash-{{ md5($group['key']) }}">
                        <thead>
                            <tr>
                                <th>{{ __('treasury.account') }}</th>
                                <th class="fin-num">{{ __('treasury.balance') }}</th>
                                <th class="fin-num">{{ __('treasury.book_usd') }}</th>
                                <th class="fin-num">{{ __('treasury.value_usd') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['rows'] as $row)
                                <tr wire:key="cash-row-{{ $row['code'] }}" data-test="balance-cash-{{ $row['code'] }}">
                                    <td><span dir="ltr">{{ $row['code'] }}</span> · {{ $row['name'] }}</td>
                                    <td class="fin-num"><x-money :amount="$row['orig']" :currency="$row['currency']" /></td>
                                    <td class="fin-num"><x-money :amount="$row['usd']" /></td>
                                    <td class="fin-num">@if ($row['value'] !== null)<x-money :amount="$row['value']" />@else — @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="font-semibold">
                                <td colspan="3">{{ __('balances.total') }}</td>
                                <td class="fin-num"><x-money :amount="$group['value']" /></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </x-ui.panel>
        @empty
            <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('treasury.no_money') }}</p>
        @endforelse

        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.stat-tile :label="__('treasury.total_value')" :value="$amount($cash['total_value'])" unit="USD" icon="banknotes" data-test="balances-cash-total" />
            <x-ui.stat-tile :label="__('treasury.total_book')" :value="$amount($cash['total_usd'])" unit="USD" icon="book-open" />
        </div>
    @endif
</div>
