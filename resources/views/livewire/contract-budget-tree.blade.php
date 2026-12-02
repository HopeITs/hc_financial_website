{{--
    A budget folded like the chart of accounts (finance feedback of 2026-12-02): one row per group (category or expense
    account) with its totals and a bar of what is spent; a click opens it to its lines. Included by contract-budget with
    $groups, and $withProject when the lines of every project are shown together.
--}}
<div class="budget-tree" data-test="budget-tree">
    <div class="budget-row budget-head" aria-hidden="true">
        <span>{{ __('contracts.budget_line') }}</span>
        <span class="fin-num">{{ __('contracts.budget_amount') }}</span>
        <span class="fin-num">{{ __('contracts.actual_spent') }}</span>
        <span class="fin-num">{{ __('contracts.actual_remaining') }}</span>
        <span></span>
    </div>

    @forelse ($groups as $group)
        <div x-data="{ open: {{ count($groups) <= 3 ? 'true' : 'false' }} }" x-on:budget-fold.window="open = $event.detail" wire:key="group-{{ $withProject ? 'all' : $current }}-{{ $group['key'] }}" class="budget-group" data-test="budget-group">
            <div class="budget-row budget-group-row" x-on:click="open = ! open" x-bind:aria-expanded="open || search !== ''" role="button" tabindex="0" x-on:keydown.enter.prevent="open = ! open" x-on:keydown.space.prevent="open = ! open">
                <span class="flex min-w-0 items-center gap-2">
                    <flux:icon name="chevron-right" variant="micro" class="size-4 shrink-0 text-secondary-medium transition-transform rtl:-scale-x-100 dark:text-ink-muted" x-bind:class="open || search !== '' ? 'rotate-90 rtl:-rotate-90' : ''" />
                    @if ($group['code'] !== '')
                        <span dir="ltr" class="shrink-0 font-mono text-xs text-secondary-medium dark:text-ink-muted">{{ $group['code'] }}</span>
                    @endif
                    <span class="truncate font-bold text-secondary-dark dark:text-ink">{{ $group['label'] }}</span>
                    <span class="budget-count">{{ count($group['lines']) }}</span>
                </span>
                <span class="fin-num" data-label="{{ __('contracts.budget_amount') }}"><x-money :amount="$group['budget']" /></span>
                <span class="fin-num" data-label="{{ __('contracts.actual_spent') }}"><x-money :amount="$group['spent']" /></span>
                <span class="fin-num" data-label="{{ __('contracts.actual_remaining') }}"><x-money :amount="$group['remaining']" /></span>
                <span class="budget-used"><progress @class(['budget-bar', 'budget-bar-over' => $group['over']]) max="100" value="{{ $group['used'] }}"></progress><span>{{ $group['used'] }}%</span></span>
            </div>

            <div x-show="open || search !== ''" x-cloak>
                @foreach ($group['lines'] as $row)
                    @php($line = $row['line'])
                    @if ($canChange && $editKey === $line->key)
                        {{-- Changing a line (finance request of 2026-11-30): a used line keeps its project, name and account. --}}
                        <div wire:key="edit-{{ md5($line->key) }}" class="budget-edit" data-test="edit-line-row">
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                                <x-ui.form-select wire:model="edit.project" :label="__('contracts.project')" :disabled="$used[$line->key] ?? false" data-test="edit-project">
                                    @foreach ($sections as $other)
                                        <option value="{{ $other['share']->project_code }}">{{ $other['share']->project_code }} — {{ $other['share']->project?->name }}</option>
                                    @endforeach
                                </x-ui.form-select>
                                <div class="lg:col-span-2"><x-ui.form-input wire:model="edit.name" :label="__('contracts.budget_line')" maxlength="200" :disabled="$used[$line->key] ?? false" data-test="edit-name" /></div>
                                <x-ui.form-select wire:model="edit.account" :label="__('contracts.budget_account')" searchable :disabled="$used[$line->key] ?? false" data-test="edit-account">
                                    @foreach ($accounts as $code => $label)
                                        <option value="{{ $code }}">{{ $label }}</option>
                                    @endforeach
                                </x-ui.form-select>
                                <x-ui.form-input wire:model="edit.amount" type="number" step="0.01" min="0" dir="ltr" :label="__('contracts.budget_amount').' ('.$contract->currency.')'" data-test="edit-amount" />
                                @if ($hasCategories)
                                    <x-ui.form-input wire:model="edit.category" :label="__('contracts.budget_category')" maxlength="200" data-test="edit-category" />
                                @endif
                            </div>
                            @if ($used[$line->key] ?? false)
                                <p class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('contracts.budget_line_used_hint') }}</p>
                            @endif
                            <div class="flex gap-2">
                                <x-ui.button size="sm" tone="primary" icon="check" wire:click="saveLine" data-test="save-line">{{ __('contracts.save') }}</x-ui.button>
                                <x-ui.button size="sm" tone="ghost" wire:click="cancelEdit">{{ __('contracts.cancel') }}</x-ui.button>
                            </div>
                        </div>
                        @continue
                    @endif
                    <div wire:key="line-{{ md5($line->key) }}" class="budget-row budget-line" data-search="{{ $row['search'] }}" x-show="search === '' || $el.dataset.search.includes(search.toLowerCase())">
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate text-secondary-dark dark:text-ink">
                                @if ($withProject)
                                    <span dir="ltr" class="budget-tag">{{ $line->project_code }}</span>
                                @endif
                                {{ $line->name }}
                            </span>
                            <span class="truncate text-xs text-secondary-medium dark:text-ink-muted">
                                @if ($groupBy === 'account')
                                    {{ $line->category }}
                                @else
                                    <span dir="ltr">{{ $line->account_code }}</span> {{ app()->getLocale() === 'ar' ? $line->account?->name_ar : $line->account?->name_en }}
                                @endif
                            </span>
                        </span>
                        <span class="fin-num" data-label="{{ __('contracts.budget_amount') }}"><x-money :amount="$line->budget" /></span>
                        <span class="fin-num" data-label="{{ __('contracts.actual_spent') }}" data-test="spent-{{ $line->key }}"><x-money :amount="$row['spent']" /></span>
                        <span class="fin-num" data-label="{{ __('contracts.actual_remaining') }}"><x-money :amount="$row['remaining']" /></span>
                        <span class="budget-used">
                            <progress @class(['budget-bar', 'budget-bar-over' => $row['over']]) max="100" value="{{ $row['used'] }}"></progress>
                            @if ($canChange)
                                <span class="inline-flex whitespace-nowrap">
                                    <x-ui.button size="xs" tone="ghost" icon="pencil-square" wire:click="editLine({{ \Illuminate\Support\Js::from($line->key) }})" :aria-label="__('contracts.budget_line_edit')" :tooltip="__('contracts.budget_line_edit')" data-test="edit-line-{{ $line->key }}" />
                                    <x-ui.button size="xs" tone="ghost" icon="trash" wire:click="removeLine({{ \Illuminate\Support\Js::from($line->key) }})" wire:confirm="{{ __('contracts.remove_confirm') }}" :aria-label="__('contracts.remove')" :tooltip="__('contracts.remove')" />
                                </span>
                            @else
                                <span>{{ $row['used'] }}%</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <p class="p-4 text-sm text-secondary-medium dark:text-ink-muted">{{ __('contracts.budget_no_lines') }}</p>
    @endforelse
</div>
