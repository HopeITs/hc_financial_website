<div class="flex flex-col gap-4" x-data="{ search: '' }" data-test="contract-budget">
    @if ($notice)
        <div class="rounded-lg border border-secondary-soft bg-white px-4 py-2 text-sm dark:border-line dark:bg-surface-1" role="status" data-test="budget-notice">{{ $notice }}</div>
    @endif

    @if ($problems !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="budget-problems">
            @foreach ($problems as $problem)
                <p>{{ $problem }}</p>
            @endforeach
        </div>
    @endif

    @if ($needsMatching)
        <div class="rounded-lg border border-status-warn bg-status-warn-soft px-4 py-2 text-sm text-status-warn" role="status" data-test="budget-needs-matching">{{ __('contracts.budget_match_after_approval') }}</div>
    @endif

    {{--
        The budget (finance feedback of 2026-12-02): a tab for every project together and one for each project. Each
        shows its totals, then its lines folded into groups like the chart of accounts, with a search over the lines.
    --}}
    <x-ui.panel :title="__('contracts.budget_title')" :subtitle="__('contracts.budget_hint', ['currency' => $contract->currency])">
        @if ($sections->isEmpty())
            <p class="p-4 text-sm text-secondary-medium dark:text-ink-muted">{{ __('contracts.budget_needs_project') }}</p>
        @else
            <div class="flex flex-col gap-3 border-b border-secondary-soft p-4 dark:border-line">
                @if ($sections->count() > 1)
                    <x-ui.view-toggle wire-model="view" :active="$current" :label="__('contracts.budget_tabs')" class="max-w-full overflow-x-auto" data-test="budget-tabs"
                        :options="collect([['key' => 'all', 'label' => __('contracts.budget_all'), 'icon' => 'squares-2x2']])->concat($sections->map(fn (array $section): array => ['key' => $section['share']->project_code, 'label' => $section['share']->project_code.' · '.$section['share']->project?->name]))->all()" />
                @endif
                <div class="flex flex-wrap items-center gap-2">
                    <div class="min-w-48 flex-1">
                        <x-ui.input type="search" size="sm" icon="magnifying-glass" x-model.debounce.150ms="search" :placeholder="__('contracts.budget_search')" :aria-label="__('contracts.budget_search')" data-test="budget-search" />
                    </div>
                    @if ($hasCategories)
                        <x-ui.view-toggle wire-model="groupBy" :active="$groupBy" :label="__('contracts.budget_group_by')" data-test="budget-group-by"
                            :options="[['key' => 'category', 'label' => __('contracts.budget_group_category'), 'icon' => 'folder'], ['key' => 'account', 'label' => __('contracts.budget_group_account'), 'icon' => 'book-open']]" />
                    @endif
                    <x-ui.button size="sm" tone="ghost" icon="chevron-double-down" x-on:click="$dispatch('budget-fold', true)" data-test="budget-open-all">{{ __('contracts.budget_open_all') }}</x-ui.button>
                    <x-ui.button size="sm" tone="ghost" icon="chevron-double-up" x-on:click="$dispatch('budget-fold', false)" data-test="budget-close-all">{{ __('contracts.budget_close_all') }}</x-ui.button>
                </div>
            </div>

            @if ($current === 'all')
                {{-- Every project together: the totals, one row per project (a click opens its tab), then all lines. --}}
                <div class="flex flex-col gap-4 p-4" data-test="budget-all">
                    <div class="budget-summary">
                        <div><span>{{ __('contracts.budget_share') }}</span><x-money :amount="$overall['share']" :currency="$contract->currency" /></div>
                        <div><span>{{ __('contracts.budget_total') }}</span><x-money :amount="$overall['total']" /></div>
                        <div><span>{{ __('contracts.actual_spent') }}</span><x-money :amount="$overall['spent']" /></div>
                        <div><span>{{ __('contracts.actual_remaining') }}</span><x-money :amount="$overall['remaining']" /></div>
                        <div><span>{{ __('contracts.actual_received') }}</span><x-money :amount="$overall['received']" /></div>
                        <div class="budget-summary-bar"><span>{{ __('contracts.budget_used', ['percent' => $overall['used']]) }}</span><progress class="budget-bar" max="100" value="{{ $overall['used'] }}"></progress></div>
                    </div>

                    <div class="budget-tree" data-test="budget-projects">
                        <div class="budget-row budget-head" aria-hidden="true">
                            <span>{{ __('contracts.project') }}</span>
                            <span class="fin-num">{{ __('contracts.budget_total') }}</span>
                            <span class="fin-num">{{ __('contracts.actual_spent') }}</span>
                            <span class="fin-num">{{ __('contracts.actual_remaining') }}</span>
                            <span></span>
                        </div>
                        @foreach ($sections as $section)
                            @php($code = $section['share']->project_code)
                            <div wire:key="project-row-{{ $code }}" class="budget-row budget-group-row" wire:click="showProject(@js($code))" role="button" tabindex="0" x-on:keydown.enter.prevent="$wire.showProject(@js($code))" data-test="budget-project-{{ $code }}">
                                <span class="flex min-w-0 flex-col">
                                    <span class="truncate font-bold text-secondary-dark dark:text-ink"><span dir="ltr" class="budget-tag">{{ $code }}</span> {{ $section['share']->project?->name }}</span>
                                    <span class="flex flex-wrap items-center gap-2 text-xs text-secondary-medium dark:text-ink-muted">
                                        {{ __('contracts.budget_share') }}: <x-money :amount="$section['share']->amount" />
                                        @if ($section['balanced'])
                                            <flux:badge size="sm" color="green">{{ __('contracts.budget_balanced') }}</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="amber">{{ __('contracts.budget_unbalanced') }}</flux:badge>
                                        @endif
                                    </span>
                                </span>
                                <span class="fin-num" data-label="{{ __('contracts.budget_amount') }}"><x-money :amount="$section['total']" /></span>
                                <span class="fin-num" data-label="{{ __('contracts.actual_spent') }}"><x-money :amount="$section['spent']" /></span>
                                <span class="fin-num" data-label="{{ __('contracts.actual_remaining') }}"><x-money :amount="$section['remaining']" /></span>
                                <span class="budget-used"><progress class="budget-bar" max="100" value="{{ $section['used'] }}"></progress><span>{{ $section['used'] }}%</span></span>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex flex-col gap-2">
                        <h3 class="text-xs font-extrabold uppercase tracking-widest text-secondary-medium rtl:text-sm rtl:tracking-normal dark:text-ink-muted">{{ __('contracts.budget_all_lines') }}</h3>
                        @include('livewire.contract-budget-tree', ['groups' => $allGroups, 'withProject' => true])
                    </div>
                </div>
            @else
                @php($section = $sections->first(fn (array $section): bool => $section['share']->project_code === $current))
                <div class="flex flex-col gap-4 p-4" wire:key="budget-{{ $current }}" data-test="budget-{{ $current }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-bold text-secondary-dark dark:text-ink"><span dir="ltr">{{ $current }}</span> — {{ $section['share']->project?->name }}</h3>
                        @if ($section['balanced'])
                            <flux:badge size="sm" color="green">{{ __('contracts.budget_balanced') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="amber">{{ __('contracts.budget_unbalanced') }}</flux:badge>
                        @endif
                    </div>
                    <div class="budget-summary">
                        <div><span>{{ __('contracts.budget_share') }}</span><x-money :amount="$section['share']->amount" :currency="$contract->currency" /></div>
                        <div><span>{{ __('contracts.budget_total') }}</span><x-money :amount="$section['total']" /></div>
                        <div><span>{{ __('contracts.actual_spent') }}</span><x-money :amount="$section['spent']" /></div>
                        <div><span>{{ __('contracts.actual_remaining') }}</span><x-money :amount="$section['remaining']" /></div>
                        <div data-test="received-{{ $current }}"><span>{{ __('contracts.actual_received') }}</span><x-money :amount="$section['received']" /></div>
                        <div class="budget-summary-bar"><span>{{ __('contracts.budget_used', ['percent' => $section['used']]) }}</span><progress class="budget-bar" max="100" value="{{ $section['used'] }}"></progress></div>
                    </div>

                    @include('livewire.contract-budget-tree', ['groups' => $section['groups'], 'withProject' => false])

                    @if ($canChange)
                        {{-- A new line or a whole Excel budget, for this project; each opens on request to keep the page short. --}}
                        <div x-data="{ adding: {{ $section['lines']->isEmpty() || $errors->hasAny(['lineName', 'lineAccount', 'lineAmount', 'lineProject']) ? 'true' : 'false' }}, importing: {{ $errors->has('budgetFile') ? 'true' : 'false' }} }" class="flex flex-col gap-3">
                            <div class="flex flex-wrap gap-2">
                                <x-ui.button size="sm" icon="plus" x-on:click="adding = ! adding; importing = false" data-test="budget-open-add">{{ __('contracts.budget_add_line') }}</x-ui.button>
                                <x-ui.button size="sm" icon="document-arrow-up" x-on:click="importing = ! importing; adding = false" data-test="budget-open-import">{{ __('contracts.import_title') }}</x-ui.button>
                                <x-ui.button size="sm" tone="ghost" icon="arrow-down-tray" wire:click="budgetTemplate" data-test="budget-template">{{ __('contracts.budget_template') }}</x-ui.button>
                            </div>

                            <form x-show="adding" x-cloak wire:submit="addLine" class="flex flex-wrap items-end gap-3 rounded-xl border border-secondary-soft p-4 dark:border-line" data-test="budget-form">
                                <x-ui.form-input wire:model="lineName" :label="__('contracts.budget_line')" maxlength="200" required class="min-w-56 flex-1" data-test="budget-name" />
                                @if ($hasCategories)
                                    <x-ui.form-input wire:model="lineCategory" :label="__('contracts.budget_category')" maxlength="200" class="min-w-40" data-test="budget-category" />
                                @endif
                                <x-ui.form-select wire:model="lineAccount" :label="__('contracts.budget_account')" :placeholder="__('contracts.choose')" required searchable class="min-w-64" data-test="budget-account">
                                    <option value="">{{ __('contracts.choose') }}</option>
                                    @foreach ($accounts as $code => $label)
                                        <option value="{{ $code }}">{{ $label }}</option>
                                    @endforeach
                                </x-ui.form-select>
                                <x-ui.form-input wire:model="lineAmount" type="number" step="0.01" min="0" :label="__('contracts.budget_amount').' ('.$contract->currency.')'" dir="ltr" required data-test="budget-amount" />
                                <x-ui.button type="submit" tone="primary" icon="plus" data-test="add-budget-line">{{ __('contracts.budget_add_line') }}</x-ui.button>
                                @error('lineProject') <span class="w-full text-xs text-status-critical">{{ $message }}</span> @enderror
                            </form>

                            @if ($importRows === [])
                                <form x-show="importing" x-cloak wire:submit="readBudgetFile" class="flex flex-col gap-3 rounded-xl border border-secondary-soft p-4 dark:border-line" data-test="budget-import-form">
                                    <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('contracts.import_hint') }}</p>
                                    <div class="flex flex-wrap items-end gap-3">
                                        <div class="flex flex-col gap-1">
                                            <input type="file" wire:model="budgetFile" accept=".xlsx" class="text-sm" data-test="import-file">
                                            @error('budgetFile') <span class="text-xs text-status-critical">{{ $message }}</span> @enderror
                                        </div>
                                        <x-ui.button type="submit" icon="document-arrow-up" wire:loading.attr="disabled" wire:target="budgetFile,readBudgetFile" data-test="read-budget-file">{{ __('contracts.import_read') }}</x-ui.button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            <p class="px-4 pb-4 text-xs text-secondary-medium dark:text-ink-muted" data-test="actuals-note">{{ __('contracts.actuals_note') }}</p>

            @if ($canChange && $importRows !== [])
            <div class="flex flex-col gap-3 border-t border-secondary-soft p-4 dark:border-line" data-test="budget-import-preview">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    {{-- The project the lines go to can still change before they are added (finance request of 2026-11-30). --}}
                    <div class="w-72">
                        <x-ui.form-select wire:model.live="importProject" :label="__('contracts.import_to_project')" data-test="preview-project">
                            @foreach ($sections as $section)
                                <option value="{{ $section['share']->project_code }}">{{ $section['share']->project_code }} — {{ $section['share']->project?->name }}</option>
                            @endforeach
                        </x-ui.form-select>
                    </div>
                    <span class="inline-flex flex-wrap items-center gap-2 text-sm">
                        <span>{{ __('contracts.import_total') }}: <x-money :amount="$importTotal" :currency="$contract->currency" /> / <x-money :amount="$importShare" /></span>
                        @if ($importMatches)
                            <flux:badge size="sm" color="green">{{ __('contracts.budget_balanced') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="amber">{{ __('contracts.budget_unbalanced') }}</flux:badge>
                        @endif
                    </span>
                </div>
                <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('contracts.import_check_hint') }}</p>
                @if ($importOtherCurrency !== [])
                    <div class="rounded-lg border border-status-warn bg-status-warn-soft px-4 py-2 text-sm text-status-warn" role="status" data-test="import-currency-warning">{{ __('contracts.import_other_currency', ['found' => implode(', ', $importOtherCurrency), 'currency' => $contract->currency]) }}</div>
                @endif
                @if ($importUnassigned > 0)
                    <div class="rounded-lg border border-status-warn bg-status-warn-soft px-4 py-2 text-sm text-status-warn" role="status" data-test="import-unassigned">{{ trans_choice('contracts.import_unassigned', $importUnassigned, ['count' => $importUnassigned]) }}</div>
                @endif
                <div class="fin-table-wrap">
                    <table class="fin-table" data-test="import-table">
                        <thead>
                            <tr>
                                <th>{{ __('contracts.import_include') }}</th>
                                <th>{{ __('contracts.budget_line') }}</th>
                                <th>{{ __('contracts.budget_account') }}</th>
                                <th>{{ __('contracts.import_why') }}</th>
                                <th class="fin-num">{{ __('contracts.budget_amount') }} ({{ $contract->currency }})</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($importRows as $i => $row)
                                <tr wire:key="import-{{ $i }}">
                                    <td><flux:checkbox wire:model.live="importRows.{{ $i }}.include" :aria-label="__('contracts.import_include')" /></td>
                                    <td>
                                        <x-ui.input wire:model="importRows.{{ $i }}.name" maxlength="200" size="sm" :aria-label="__('contracts.budget_line')" class="min-w-48" />
                                        @if ($row['category'] !== '')
                                            <span class="text-xs text-secondary-medium dark:text-ink-muted">{{ $row['category'] }}</span>
                                        @endif
                                        @if ($row['note'] === 'duplicate')
                                            <span class="block text-xs text-status-warn">{{ __('contracts.import_duplicate_note') }}</span>
                                        @endif
                                        @error("importRows.$i.name") <span class="block text-xs text-status-critical">{{ $message }}</span> @enderror
                                    </td>
                                    <td>
                                        <div class="form-box">
                                            <x-ui.form-select bare wire:model.live="importRows.{{ $i }}.account" :label="__('contracts.budget_account')" data-test="import-account-{{ $i }}">
                                                <option value="">{{ __('contracts.choose') }}</option>
                                                @foreach ($accounts as $code => $label)
                                                    <option value="{{ $code }}">{{ $label }}</option>
                                                @endforeach
                                            </x-ui.form-select>
                                        </div>
                                        @error("importRows.$i.account") <span class="text-xs text-status-critical">{{ $message }}</span> @enderror
                                    </td>
                                    <td>
                                        @if ($row['source'] === 'rule')
                                            <flux:badge size="sm" color="green">{{ __('contracts.import_source_rule') }}</flux:badge>
                                        @elseif ($row['source'] === 'learned')
                                            <flux:badge size="sm" color="green">{{ __('contracts.import_source_learned') }}</flux:badge>
                                        @elseif ($row['source'] === 'chart')
                                            <flux:badge size="sm" color="amber">{{ __('contracts.import_source_chart') }}</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc">{{ __('contracts.import_source_none') }}</flux:badge>
                                        @endif
                                    </td>
                                    <td class="fin-num">
                                        <x-ui.input type="number" step="0.01" min="0" wire:model.blur="importRows.{{ $i }}.amount" size="sm" dir="ltr" :aria-label="__('contracts.budget_amount')" class="w-32 tabular-nums" />
                                        @error("importRows.$i.amount") <span class="text-xs text-status-critical">{{ $message }}</span> @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button tone="primary" icon="check" wire:click="importBudget" wire:confirm="{{ __('contracts.import_confirm') }}" data-test="import-budget">{{ __('contracts.import_add_all') }}</x-ui.button>
                    <x-ui.button tone="ghost" wire:click="cancelImport" data-test="cancel-import">{{ __('contracts.cancel') }}</x-ui.button>
                </div>
            </div>
            @endif
        @endif
    </x-ui.panel>

    {{-- The budget's changes have their own tab (finance request of 2026-11-30); here, only a link to it. --}}
    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-secondary-soft px-4 py-2 text-sm dark:border-line" data-test="budget-history">
        <span class="text-secondary-medium dark:text-ink-muted">
            {{ trans_choice('contracts.history_count', $changeCount, ['count' => $changeCount]) }}
            @if ($lastChange)
                · {{ __('contracts.history_last', ['what' => __('contracts.audit_actions.'.$lastChange->action), 'when' => $lastChange->created_at?->format('d/m/Y')]) }}
            @endif
        </span>
        <x-ui.button size="sm" tone="ghost" icon="clock" :href="route('funding.agreements.show', ['contract' => $contract->id, 'tab' => 'changes'])" wire:navigate data-test="open-history">{{ __('contracts.history_open') }}</x-ui.button>
    </div>
</div>
