{{--
    One account of the chart tree (finance feedback of 2026-12-02, like an agreement's budget): a header account is a
    row that opens to the accounts below it, with its rolled-up balance; a posting account is a line under it. A click
    on the code or the name opens the account's page. Included by livewire/chart.blade.php, and by itself for each level.
--}}
@php
    $row = $node['account'];
    $isHeader = $node['children'] !== [];
    $depthClass = 'tree-depth-'.min($node['depth'], 4);
@endphp
@if ($isHeader)
    <div x-data="{ open: {{ $node['depth'] === 0 || $openAll ? 'true' : 'false' }} }" x-on:chart-fold.window="open = $event.detail" wire:key="node-{{ $row->code }}" @class(['budget-group' => $node['depth'] === 0]) data-test="chart-node-{{ $row->code }}">
        <div @class(['budget-row chart-row budget-group-row', $depthClass]) x-on:click="open = ! open" x-bind:aria-expanded="open" role="button" tabindex="0" x-on:keydown.enter.prevent="open = ! open" x-on:keydown.space.prevent="open = ! open">
            <span class="flex min-w-0 items-center gap-2">
                <flux:icon name="chevron-right" variant="micro" class="size-4 shrink-0 text-secondary-medium transition-transform rtl:-scale-x-100 dark:text-ink-muted" x-bind:class="open ? 'rotate-90 rtl:-rotate-90' : ''" />
                <a href="{{ route('chart', ['account' => $row->code]) }}" wire:navigate x-on:click.stop dir="ltr" class="shrink-0 font-mono text-xs font-semibold text-primary hover:underline dark:text-brand-text">{{ $row->code }}</a>
                <span class="truncate font-bold text-secondary-dark dark:text-ink">{{ $row->localizedName() }}</span>
                <span class="budget-count" title="{{ __('chart.posting_accounts', ['count' => $node['postings']]) }}">{{ $node['postings'] }}</span>
                @unless ($row->is_active)
                    <flux:badge size="sm">{{ __('chart.inactive') }}</flux:badge>
                @endunless
            </span>
            <span class="fin-num" data-label="{{ __('chart.balance') }}">
                <x-money :amount="$balances[$row->code] ?? '0.00'" />
                @if (in_array($row->code, $computed, true))
                    <span class="ms-1 text-xs text-ink-muted" title="{{ __('chart.computed_hint') }}" data-test="computed-{{ $row->code }}">{{ __('chart.computed') }}</span>
                @endif
            </span>
            @include('livewire.chart-tree-own', ['code' => $row->code])
        </div>
        <div x-show="open" x-cloak>
            @foreach ($node['children'] as $child)
                @include('livewire.chart-tree-node', ['node' => $child])
            @endforeach
        </div>
    </div>
@else
    <div wire:key="node-{{ $row->code }}" @class(['budget-row chart-row', 'budget-line' => $node['depth'] > 0, $depthClass]) data-test="row-{{ $row->code }}">
        <span class="flex min-w-0 flex-col">
            <span class="flex min-w-0 items-center gap-2">
                <a href="{{ route('chart', ['account' => $row->code]) }}" wire:navigate dir="ltr" class="shrink-0 font-mono text-xs font-semibold text-primary hover:underline dark:text-brand-text">{{ $row->code }}</a>
                <a href="{{ route('chart', ['account' => $row->code]) }}" wire:navigate class="truncate text-secondary-dark hover:underline dark:text-ink">{{ $row->localizedName() }}</a>
                @unless ($row->is_active)
                    <flux:badge size="sm">{{ __('chart.inactive') }}</flux:badge>
                @endunless
            </span>
            <span class="truncate text-xs text-secondary-medium dark:text-ink-muted">
                {{ $row->currency === 'Any' ? __('chart.any_currency') : ($row->currency ?: '—') }}@if ($row->city) · {{ $row->city }}@endif
            </span>
        </span>
        <span class="fin-num" data-label="{{ __('chart.balance') }}">
                <x-money :amount="$balances[$row->code] ?? '0.00'" />
                @if (in_array($row->code, $computed, true))
                    <span class="ms-1 text-xs text-ink-muted" title="{{ __('chart.computed_hint') }}" data-test="computed-{{ $row->code }}">{{ __('chart.computed') }}</span>
                @endif
            </span>
        @include('livewire.chart-tree-own', ['code' => $row->code])
    </div>
@endif
