@php
    $cell = 'w-full min-w-16 rounded-md border border-secondary-light bg-white px-2 py-1.5 text-sm text-secondary-dark disabled:opacity-60 dark:border-field-line dark:bg-surface-2 dark:text-ink';
    $draft = $current?->status === \App\Models\Payroll::DRAFT;
@endphp

<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="payroll">
    <x-ui.page-header :title="__('navigation.screens.payroll')" :subtitle="__('payroll.intro')" />

    <div class="flex gap-2" role="tablist">
        {{-- The salary split is the payroll's third tab, for those who may see it (finance clean-up of 2026-12-18). --}}
        @foreach ($tabs as $name)
            <x-ui.button size="sm" :tone="$tab === $name ? 'primary' : 'secondary'" wire:click="$set('tab', '{{ $name }}')" role="tab" :aria-selected="$tab === $name ? 'true' : 'false'" data-test="tab-{{ $name }}">{{ __('payroll.tabs.'.$name) }}</x-ui.button>
        @endforeach
    </div>

    @if ($tab === 'splits')
        <livewire:salaries embedded :key="'payroll-splits'" />
    @endif

    @if ($notice)
        <div class="rounded-lg border border-secondary-soft bg-white px-4 py-2 text-sm dark:border-line dark:bg-surface-1" role="status" data-test="notice">{{ $notice }}</div>
    @endif
    @if ($problems !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="problems">
            <ul class="list-disc ps-5">
                @foreach ($problems as $problem)
                    <li>{{ $problem }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($tab === 'staff')
        {{-- The staff register --}}
        @if ($staffEditing !== '')
            <x-ui.panel :title="$staffEditing === 'new' ? __('payroll.staff_new') : __('payroll.staff_edit')" data-test="staff-form">
                <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.form-input type="number" min="1" wire:model="staff.employee_id" :label="__('payroll.employee_id')" :help="__('payroll.employee_id_help')" :disabled="$editingFromHr" required data-test="s-employee-id" />
                    <x-ui.form-input wire:model="staff.name" :label="__('payroll.name')" :disabled="$editingFromHr" required data-test="s-name" />
                    <x-ui.form-input wire:model="staff.position" :label="__('payroll.position')" :disabled="$editingFromHr" data-test="s-position" />
                    <x-ui.form-select wire:model="staff.project" :label="__('payroll.project')" required data-test="s-project">
                        <option value="">{{ __('payroll.choose') }}</option>
                        @foreach ($projects as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.form-select>
                    <x-ui.form-input wire:model="staff.basic_pay" inputmode="decimal" dir="ltr" :label="__('payroll.basic_pay')" required data-test="s-basic-pay" />
                    <x-ui.form-select wire:model="staff.currency" :label="__('payroll.contract_currency')" :disabled="$editingFromHr" data-test="s-currency">
                        @foreach (\App\Services\Payroll\Payrolls::CURRENCIES as $code)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                    </x-ui.form-select>
                    <x-ui.form-select wire:model="staff.active" :label="__('payroll.active')" :disabled="$editingFromHr">
                        <option value="1">{{ __('payroll.yes') }}</option>
                        <option value="0">{{ __('payroll.no') }}</option>
                    </x-ui.form-select>
                    @if ($editingFromHr)
                        <p class="text-sm text-secondary-medium sm:col-span-2 lg:col-span-4 dark:text-ink-muted" data-test="s-from-hr">{{ __('payroll.hr.form_hint') }}</p>
                    @endif
                    <div class="flex items-end gap-3">
                        <x-ui.button tone="primary" icon="check" wire:click="saveStaff" data-test="save-staff">{{ __('payroll.save') }}</x-ui.button>
                        <x-ui.button tone="ghost" wire:click="cancelStaff">{{ __('payroll.cancel') }}</x-ui.button>
                    </div>
                </div>
            </x-ui.panel>
        @endif

        {{-- The link with HC HR (finance request of 2026-12-02): when it was last read, and reading it now. --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-secondary-soft bg-white px-4 py-3 text-sm dark:border-line dark:bg-surface-1" data-test="hr-link">
            <span class="flex flex-wrap items-center gap-2 text-secondary-dark dark:text-ink">
                <flux:icon name="arrow-path-rounded-square" variant="mini" class="size-5 text-primary dark:text-brand-text" />
                @if ($hr['linked'])
                    <span data-test="hr-source">{{ __('payroll.hr.linked', ['source' => $hr['source']]) }}</span>
                    @if ($hr['last'])
                        <span class="text-secondary-medium dark:text-ink-muted">· {{ __('payroll.hr.last', ['when' => $hr['last']]) }}</span>
                    @endif
                    @unless ($hr['salaries'])
                        <flux:badge size="sm" color="amber" data-test="hr-no-salaries">{{ __('payroll.hr.no_salaries') }}</flux:badge>
                    @endunless
                @else
                    <span class="text-secondary-medium dark:text-ink-muted" data-test="hr-off">{{ __('payroll.hr.off') }}</span>
                @endif
            </span>
            @if (! $hr['linked'] && $hr['problem'])
                <div class="w-full rounded-lg border border-status-warn bg-status-warn-soft px-3 py-2 text-xs text-status-warn" data-test="hr-problem">
                    <p class="font-bold">{{ __('payroll.hr.problem_title') }}</p>
                    <p dir="ltr" class="mt-1 break-words text-start font-mono">{{ $hr['problem'] }}</p>
                </div>
            @endif
            {{-- Without an agreement linked to Tracking or the Hub, no employee's project can be found by itself (2026-12-04). --}}
            @if ($hr['linked'] && $hr['agreementsLinked'] === 0)
                <div class="w-full rounded-lg border border-status-warn bg-status-warn-soft px-3 py-2 text-xs text-status-warn" data-test="hr-no-agreements">
                    {{ __('payroll.hr.no_agreements', ['source' => $hr['source'] === 'HC Hub' ? 'HC Hub' : 'HC Tracking']) }}
                    <a href="{{ route('funding.agreements') }}" wire:navigate class="font-semibold underline">{{ __('payroll.hr.no_agreements_action') }}</a>
                </div>
            @endif
            @if ($hr['linked'] && $canEdit)
                <span class="flex flex-wrap gap-2">
                    <x-ui.button size="sm" icon="link" wire:click="openLinks" data-test="open-links">{{ __('payroll.links.open') }}</x-ui.button>
                    <x-ui.button size="sm" icon="arrow-path" wire:click="syncHr" wire:loading.attr="disabled" wire:target="syncHr" data-test="sync-hr">{{ __('payroll.hr.sync') }}</x-ui.button>
                </span>
            @endif
        </div>

        {{--
            The places of HR (a program in a city, at a center) and the finance project of each (finance request of
            2026-12-02): HC Tracking's agreements give most of them; one linked here wins, for all its employees.
        --}}
        @if ($showLinks)
            <x-ui.panel :title="__('payroll.links.title')" :subtitle="__('payroll.links.hint')" :count="count($places)" data-test="hr-links">
                <x-slot:toolbar>
                    <x-ui.button size="sm" tone="ghost" icon="x-mark" wire:click="closeLinks">{{ __('payroll.cancel') }}</x-ui.button>
                </x-slot:toolbar>
                <x-ui.scroll-table :paginate="false">
                    <table class="fin-table">
                        <thead>
                            <tr>
                                <th>{{ __('payroll.links.program') }}</th>
                                <th>{{ __('payroll.links.city') }}</th>
                                <th>{{ __('payroll.links.center') }}</th>
                                <th class="fin-num">{{ __('payroll.links.people') }}</th>
                                <th>{{ \App\Support\DataLinks::usesHub() ? __('payroll.links.source.hub') : __('payroll.links.from_tracking') }}</th>
                                <th>{{ __('payroll.links.project') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($places as $place)
                                <tr wire:key="place-{{ $place['key'] }}" data-test="place-{{ $place['key'] }}">
                                    <td>{{ $placeNames['programs'][$place['program']] ?? '#'.$place['program'] }}</td>
                                    <td>{{ $placeNames['cities'][$place['city']] ?? '#'.$place['city'] }}</td>
                                    <td>{{ $place['center'] !== null ? ($placeNames['centers'][$place['center']] ?? '#'.$place['center']) : __('payroll.links.any_center') }}</td>
                                    <td class="fin-num">{{ $place['people'] }}</td>
                                    <td>
                                        @if ($place['found'] === [])
                                            <span class="text-secondary-medium dark:text-ink-muted">—</span>
                                        @else
                                            {{ implode(' · ', $place['found']) }}
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex min-w-72 items-end gap-2">
                                            <div class="flex-1">
                                                <x-ui.form-select wire:model="placeLinks.{{ $place['key'] }}" :label="__('payroll.links.project')" :placeholder="__('payroll.links.none')" searchable data-test="link-{{ $place['key'] }}">
                                                    <option value="">{{ __('payroll.links.none') }}</option>
                                                    @foreach ($projects as $code => $label)
                                                        <option value="{{ $code }}">{{ $label }}</option>
                                                    @endforeach
                                                </x-ui.form-select>
                                            </div>
                                            <x-ui.button size="sm" tone="primary" icon="check" wire:click="saveLink('{{ $place['key'] }}')" data-test="save-link-{{ $place['key'] }}">{{ __('payroll.save') }}</x-ui.button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="fin-empty">{{ __('payroll.links.empty') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-ui.scroll-table>
            </x-ui.panel>
        @endif

        <x-ui.panel :title="__('payroll.staff_title')" :subtitle="__('payroll.staff_hint')" :count="$members->count()">
            <x-slot:toolbar>
                <livewire:excel-tools kind="staff" :key="'excel-staff'" />
                @if ($canCreate)
                    <x-ui.button size="sm" icon="plus" wire:click="newStaff" data-test="new-staff">{{ __('payroll.staff_new') }}</x-ui.button>
                @endif
            </x-slot:toolbar>
            {{-- Search, filters, order and groups (finance request of 2026-12-02). --}}
            <div class="flex flex-col gap-3 border-b border-secondary-soft p-4 dark:border-line" data-test="staff-tools">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <div class="sm:col-span-2">
                        <x-ui.form-input type="search" wire:model.live.debounce.300ms="staffSearch" :label="__('payroll.staff_tools.search')" :placeholder="__('payroll.staff_tools.search_hint')" data-test="staff-search" />
                    </div>
                    <x-ui.form-select wire:model.live="staffProject" :label="__('payroll.project')" :placeholder="__('payroll.staff_tools.all')" searchable data-test="staff-filter-project">
                        <option value="">{{ __('payroll.staff_tools.all') }}</option>
                        <option value="-">{{ __('payroll.hr.choose_project') }}</option>
                        @foreach ($projects as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.form-select>
                    <x-ui.form-select wire:model.live="staffState" :label="__('payroll.active')" :placeholder="__('payroll.staff_tools.all')" data-test="staff-filter-state">
                        <option value="">{{ __('payroll.staff_tools.all') }}</option>
                        <option value="active">{{ __('payroll.staff_tools.active') }}</option>
                        <option value="inactive">{{ __('payroll.staff_tools.inactive') }}</option>
                    </x-ui.form-select>
                    <x-ui.form-select wire:model.live="staffSource" :label="__('payroll.staff_tools.source')" :placeholder="__('payroll.staff_tools.all')" data-test="staff-filter-source">
                        <option value="">{{ __('payroll.staff_tools.all') }}</option>
                        <option value="hr">{{ __('payroll.staff_tools.from_hr') }}</option>
                        <option value="here">{{ __('payroll.staff_tools.from_here') }}</option>
                    </x-ui.form-select>
                    <x-ui.form-select wire:model.live="staffCurrency" :label="__('payroll.contract_currency')" :placeholder="__('payroll.staff_tools.all')" data-test="staff-filter-currency">
                        <option value="">{{ __('payroll.staff_tools.all') }}</option>
                        @foreach (\App\Services\Payroll\Payrolls::CURRENCIES as $code)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                    </x-ui.form-select>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-48">
                        <x-ui.form-select wire:model.live="staffGroup" :label="__('payroll.staff_tools.group_by')" :placeholder="__('payroll.staff_tools.no_groups')" data-test="staff-group">
                            <option value="">{{ __('payroll.staff_tools.no_groups') }}</option>
                            @foreach (\App\Livewire\PayrollScreen::STAFF_GROUPS as $group)
                                <option value="{{ $group }}">{{ __('payroll.staff_tools.groups.'.$group) }}</option>
                            @endforeach
                        </x-ui.form-select>
                    </div>
                    <div class="w-48">
                        <x-ui.form-select wire:model.live="staffSort" :label="__('payroll.staff_tools.sort_by')" data-test="staff-sort">
                            @foreach (\App\Livewire\PayrollScreen::STAFF_SORTS as $column)
                                <option value="{{ $column }}">{{ __('payroll.staff_tools.sorts.'.$column) }}</option>
                            @endforeach
                        </x-ui.form-select>
                    </div>
                    <x-ui.button size="sm" :icon="$staffDir === 'desc' ? 'bars-arrow-down' : 'bars-arrow-up'" wire:click="$set('staffDir', '{{ $staffDir === 'desc' ? 'asc' : 'desc' }}')" data-test="staff-dir">{{ $staffDir === 'desc' ? __('payroll.staff_tools.desc') : __('payroll.staff_tools.asc') }}</x-ui.button>
                    @if ($staffGroup !== '')
                        <x-ui.button size="sm" tone="ghost" icon="chevron-double-down" x-on:click="$dispatch('staff-fold', true)" data-test="staff-open-all">{{ __('payroll.staff_tools.open_all') }}</x-ui.button>
                        <x-ui.button size="sm" tone="ghost" icon="chevron-double-up" x-on:click="$dispatch('staff-fold', false)" data-test="staff-close-all">{{ __('payroll.staff_tools.close_all') }}</x-ui.button>
                    @endif
                    <span class="ms-auto text-sm text-secondary-medium dark:text-ink-muted" data-test="staff-shown">{{ __('payroll.staff_tools.shown', ['shown' => $members->count(), 'total' => $staffTotal]) }}</span>
                    @if ($staffSearch !== '' || $staffProject !== '' || $staffState !== '' || $staffSource !== '' || $staffCurrency !== '' || $staffGroup !== '' || $staffSort !== 'name' || $staffDir !== 'asc')
                        <x-ui.button size="sm" tone="ghost" icon="x-mark" wire:click="clearStaffFilters" data-test="staff-clear">{{ __('payroll.staff_tools.clear') }}</x-ui.button>
                    @endif
                </div>
            </div>

            @php
                $sortable = ['employee_id' => __('payroll.employee_id'), 'name' => __('payroll.name'), 'position' => __('payroll.position'), 'project' => __('payroll.project'), 'basic_pay' => __('payroll.basic_pay')];
            @endphp
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="staff-table">
                    <thead>
                        <tr>
                            @foreach ($sortable as $column => $heading)
                                <th @class(['fin-num' => $column === 'basic_pay'])>
                                    <x-ui.button size="xs" tone="ghost" wire:click="sortStaff('{{ $column }}')" :icon-trailing="$staffSort === $column ? ($staffDir === 'desc' ? 'chevron-down' : 'chevron-up') : 'chevron-up-down'" class="-mx-2" data-test="sort-{{ $column }}">{{ $heading }}</x-ui.button>
                                </th>
                            @endforeach
                            <th></th>
                        </tr>
                    </thead>
                    @forelse ($staffGroups as $group)
                        <tbody wire:key="staff-group-{{ $group['key'] }}" x-data="{ open: true }" x-on:staff-fold.window="open = $event.detail">
                            @if ($staffGroup !== '')
                                <tr class="cursor-pointer bg-surface-2 hover:bg-secondary-soft/40 dark:bg-surface-2" x-on:click="open = ! open" data-test="staff-group-row">
                                    <td colspan="4" class="font-bold text-secondary-dark dark:text-ink">
                                        <span class="inline-flex items-center gap-2">
                                            <flux:icon name="chevron-right" variant="micro" class="size-4 transition-transform rtl:-scale-x-100" x-bind:class="open ? 'rotate-90 rtl:-rotate-90' : ''" />
                                            {{ $group['label'] }}
                                            <span class="budget-count">{{ $group['members']->count() }}</span>
                                        </span>
                                    </td>
                                    <td class="fin-num font-bold">
                                        @foreach ($group['pay'] as $currency => $sum)
                                            <x-money :amount="$sum" :currency="$currency" class="block" />
                                        @endforeach
                                    </td>
                                    <td></td>
                                </tr>
                            @endif
                            @foreach ($group['members'] as $member)
                                <tr wire:key="staff-{{ $member->id }}" x-show="open" @class(['opacity-60' => ! $member->active])>
                                    <td dir="ltr" class="text-start">{{ $member->employee_id }}</td>
                                    <td class="font-medium">
                                        {{ $member->name }}
                                        @if ($member->fromHr())
                                            <flux:badge size="sm" color="sky" class="ms-1" data-test="from-hr-{{ $member->id }}">{{ __('payroll.hr.badge') }}</flux:badge>
                                        @endif
                                        @if ($member->contract_ends_on)
                                            <span class="block text-xs text-secondary-medium dark:text-ink-muted">{{ __('payroll.hr.contract_until', ['date' => $member->contract_ends_on->format('d/m/Y')]) }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $member->position }}</td>
                                    <td>
                                        @if ($member->project_code === '')
                                            <flux:badge size="sm" color="amber" data-test="no-project-{{ $member->id }}">{{ __('payroll.hr.choose_project') }}</flux:badge>
                                        @else
                                            {{ $member->project_code }}
                                            @if (in_array($member->project_source, \App\Models\StaffMember::FOLLOWS_HR, true))
                                                <span class="block text-xs text-secondary-medium dark:text-ink-muted" data-test="project-source-{{ $member->id }}">{{ __('payroll.links.source.'.$member->project_source) }}</span>
                                            @endif
                                        @endif
                                        @if ($member->project_review)
                                            <flux:badge size="sm" color="amber" class="mt-1" data-test="project-review-{{ $member->id }}">{{ __('payroll.links.review') }}</flux:badge>
                                        @endif
                                        {{-- The projects found for the employee's place in HR: one click chooses one. --}}
                                        @if ($canEdit && ($member->project_code === '' || $member->project_review) && ! empty($member->project_options))
                                            <span class="mt-1 flex flex-wrap gap-1" data-test="project-options-{{ $member->id }}">
                                                @foreach ($member->project_options as $option)
                                                    <x-ui.button size="xs" icon="check" wire:click="chooseProject({{ $member->id }}, {{ \Illuminate\Support\Js::from($option) }})" data-test="choose-{{ $member->id }}-{{ $option }}">{{ $option }}</x-ui.button>
                                                @endforeach
                                            </span>
                                        @endif
                                    </td>
                                    <td class="fin-num"><x-money :amount="$member->basic_pay" :currency="$member->currency" /></td>
                                    <td>
                                        @if ($canEdit)
                                            <x-ui.button size="sm" tone="ghost" icon="pencil-square" wire:click="editStaff({{ $member->id }})" :aria-label="__('payroll.staff_edit')" />
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @empty
                        <tbody>
                            <tr><td colspan="6"><x-ui.empty-state icon="user-group" :heading="$staffTotal > 0 ? __('payroll.staff_tools.no_match') : __('payroll.staff_none')" /></td></tr>
                        </tbody>
                    @endforelse
                </table>
            </x-ui.scroll-table>
        </x-ui.panel>
    @elseif ($tab !== 'splits')
        {{-- The payrolls --}}
        @if ($canCreate)
            <x-ui.panel :title="__('payroll.new_title')" :subtitle="__('payroll.new_hint')">
                <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4" data-test="new-payroll">
                    <div class="sm:col-span-2">
                        <x-ui.form-select wire:model="start.project" :label="__('payroll.project')" required data-test="n-project">
                            <option value="">{{ __('payroll.choose') }}</option>
                            @foreach ($projects as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </x-ui.form-select>
                    </div>
                    <x-ui.form-input type="month" wire:model="start.month" :label="__('payroll.month')" required data-test="n-month" />
                    <x-ui.form-select wire:model="start.currency" :label="__('payroll.pay_currency')" :help="__('payroll.pay_currency_help')" data-test="n-currency">
                        @foreach (\App\Services\Payroll\Payrolls::CURRENCIES as $code)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                    </x-ui.form-select>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <x-ui.button tone="primary" icon="plus" wire:click="openPayroll" data-test="open-payroll">{{ __('payroll.open') }}</x-ui.button>
                    </div>
                </div>
            </x-ui.panel>
        @endif

        <x-ui.panel :title="__('payroll.list_title')" :count="$payrolls->count()">
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="payrolls-table">
                    <thead>
                        <tr>
                            <th>{{ __('payroll.month') }}</th>
                            <th>{{ __('payroll.project') }}</th>
                            <th>{{ __('payroll.pay_currency') }}</th>
                            <th>{{ __('payroll.status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payrolls as $row)
                            <tr wire:key="payroll-{{ $row->id }}" @class(['bg-primary-soft/40' => $current?->id === $row->id])>
                                <td dir="ltr" class="text-start">{{ $row->month->format('m/Y') }}</td>
                                <td>{{ $row->project_code }} · {{ $row->project?->name }}</td>
                                <td>{{ $row->pay_currency }}</td>
                                <td><x-ui.status-badge :status="$row->status" :label="__('payroll.statuses.'.$row->status)" /></td>
                                <td><x-ui.button size="sm" tone="ghost" icon="folder-open" wire:click="select({{ $row->id }})" data-test="open-{{ $row->id }}">{{ __('payroll.show') }}</x-ui.button></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-ui.empty-state icon="banknotes" :heading="__('payroll.none')" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.scroll-table>
        </x-ui.panel>

        @if ($current !== null)
            <x-ui.panel :title="__('payroll.payroll_title', ['project' => $current->project_code, 'month' => $current->month->format('m/Y')])" :subtitle="__('payroll.statuses.'.$current->status)" data-test="payroll-panel">
                <div class="flex flex-col gap-4 p-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="{{ route('people.payroll.print', ['payroll' => $current->id, 'form' => 'summary']) }}" target="_blank" rel="noopener" class="text-sm underline" data-test="print-summary">{{ __('payroll.print_summary') }}</a>
                        <a href="{{ route('people.payroll.print', ['payroll' => $current->id, 'form' => 'payslips']) }}" target="_blank" rel="noopener" class="text-sm underline" data-test="print-payslips">{{ __('payroll.print_payslips') }}</a>
                        {{-- The month's absences, bonuses and deductions from Excel (finance request of 2026-11-25). --}}
                        <livewire:excel-tools kind="payroll_lines" :context="['payroll' => $current->id]" :key="'excel-payroll-'.$current->id.'-'.$current->status" />
                        <div class="ms-auto"><x-ui.button size="sm" tone="ghost" icon="x-mark" wire:click="closePayroll" :aria-label="__('payroll.close')" /></div>
                    </div>

                    @if ($current->return_reason && $draft)
                        <p class="text-sm text-status-critical" data-test="return-reason">{{ __('payroll.returned_because', ['reason' => $current->return_reason]) }}</p>
                    @endif

                    <div class="flex flex-wrap items-end gap-3">
                        <div class="w-56">
                            <x-ui.form-input wire:model="rate" inputmode="decimal" dir="ltr" :label="__('payroll.rate')" :help="__('payroll.rate_help')" :disabled="! $canEdit || ! in_array($current->status, ['draft', 'submitted'], true)" data-test="rate" />
                        </div>
                        @if ($canEdit && in_array($current->status, ['draft', 'submitted'], true))
                            <x-ui.button icon="arrow-path" wire:click="applyRate" data-test="apply-rate">{{ __('payroll.apply_rate') }}</x-ui.button>
                        @endif
                    </div>

                    <x-ui.scroll-table :paginate="false">
                        <table class="fin-table" data-test="lines-table">
                            <thead>
                                <tr>
                                    <th>{{ __('payroll.employee') }}</th>
                                    <th class="fin-num">{{ __('payroll.basic_pay') }}</th>
                                    <th class="fin-num">{{ __('payroll.adjustment') }}</th>
                                    <th class="fin-num">{{ __('payroll.unpaid_days') }}</th>
                                    <th class="fin-num">{{ __('payroll.unpaid_leave') }}</th>
                                    <th class="fin-num">{{ __('payroll.other_deductions') }}</th>
                                    <th>{{ __('payroll.notes') }}</th>
                                    <th class="fin-num">{{ __('payroll.net') }}</th>
                                    <th class="fin-num">{{ __('payroll.net_paid', ['currency' => $current->pay_currency]) }}</th>
                                    <th>{{ __('payroll.allocations') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($current->lines as $line)
                                    <tr wire:key="line-{{ $line->id }}" data-test="line-{{ $line->employee_id }}">
                                        <td class="font-medium">{{ $line->name }} <span class="block text-xs text-secondary-medium dark:text-ink-muted">#{{ $line->employee_id }} · {{ $line->position }}</span></td>
                                        <td class="fin-num"><x-money :amount="$line->basic_pay" :currency="$line->currency" /></td>
                                        <td><input type="text" inputmode="decimal" dir="ltr" wire:model="edits.{{ $line->id }}.adjustment" class="{{ $cell }} text-end" @disabled(! $draft || ! $canEdit) aria-label="{{ __('payroll.adjustment') }} {{ $line->name }}" data-test="adjustment-{{ $line->employee_id }}"></td>
                                        <td><input type="text" inputmode="decimal" dir="ltr" wire:model="edits.{{ $line->id }}.unpaid_days" class="{{ $cell }} text-end" @disabled(! $draft || ! $canEdit) aria-label="{{ __('payroll.unpaid_days') }} {{ $line->name }}" data-test="days-{{ $line->employee_id }}"></td>
                                        <td class="fin-num"><x-money :amount="$line->unpaid_leave" :currency="$line->currency" /></td>
                                        <td><input type="text" inputmode="decimal" dir="ltr" wire:model="edits.{{ $line->id }}.other_deductions" class="{{ $cell }} text-end" @disabled(! $draft || ! $canEdit) aria-label="{{ __('payroll.other_deductions') }} {{ $line->name }}" data-test="other-{{ $line->employee_id }}"></td>
                                        <td><input type="text" wire:model="edits.{{ $line->id }}.notes" class="{{ $cell }}" @disabled(! $draft || ! $canEdit) aria-label="{{ __('payroll.notes') }} {{ $line->name }}"></td>
                                        <td class="fin-num font-semibold"><x-money :amount="$line->net" :currency="$line->currency" /></td>
                                        <td class="fin-num font-semibold" data-test="net-paid-{{ $line->employee_id }}"><x-money :amount="$line->net_paid" :currency="$current->pay_currency" /></td>
                                        <td class="text-xs">
                                            @forelse ($line->allocations ?? [] as $share)
                                                <span class="block">{{ $share['name'] }} · {{ rtrim(rtrim($share['percent'], '0'), '.') }}%</span>
                                            @empty
                                                <span class="text-status-critical">{{ __('payroll.no_split') }}</span>
                                            @endforelse
                                        </td>
                                        <td class="whitespace-nowrap">
                                            {{-- This employee's payslip on its own, to hand over or keep with the voucher (2026-12-18). --}}
                                            <x-ui.button size="sm" tone="ghost" icon="printer" :href="route(\App\Support\Navigation::routeName('payroll').'.print', ['payroll' => $current->id, 'form' => 'payslips', 'employee' => $line->employee_id])" target="_blank" :aria-label="__('payroll.payslip_of', ['name' => $line->name])" :tooltip="__('payroll.payslip_of', ['name' => $line->name])" data-test="payslip-print-{{ $line->employee_id }}" />
                                            @if ($draft && $canEdit)
                                                <x-ui.button size="sm" tone="ghost" icon="trash" wire:click="removeLine({{ $line->id }})" wire:confirm="{{ __('payroll.remove_line_confirm') }}" :aria-label="__('payroll.remove_line')" />
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="8" class="font-semibold">{{ __('payroll.total') }}</td>
                                    <td class="fin-num font-semibold" data-test="total-paid"><x-money :amount="$totals['paid']" :currency="$current->pay_currency" /></td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </x-ui.scroll-table>

                    <x-signatures.panel :signed="$signed" :may-sign="$maySign" :hint="$mayApprove && ! $hasSignature" />

                    <x-ui.action-bar data-test="payroll-actions">
                        @if ($draft && $canEdit)
                            <x-ui.button icon="check" wire:click="saveLines" data-test="save-lines">{{ __('payroll.save_lines') }}</x-ui.button>
                            <x-ui.button icon="user-plus" wire:click="addStaff" data-test="add-staff">{{ __('payroll.add_staff') }}</x-ui.button>
                            <x-ui.button tone="primary" icon="paper-airplane" wire:click="submit" data-test="submit-payroll">{{ __('payroll.submit') }}</x-ui.button>
                            @if ($canDelete)
                                <x-ui.button tone="ghost" icon="trash" wire:click="deletePayroll" wire:confirm="{{ __('payroll.delete_confirm') }}" data-test="delete-payroll">{{ __('payroll.delete') }}</x-ui.button>
                            @endif
                        @endif

                        @if ($mayApprove)
                            @if ($hasSignature)
                                <x-signatures.pin />
                            @endif
                            <x-ui.button tone="primary" icon="check" wire:click="approve" data-test="approve-payroll">{{ __('payroll.approve') }}</x-ui.button>
                            <div class="w-72"><x-ui.form-input wire:model="returnReason" :label="__('payroll.return_reason')" /></div>
                            <x-ui.button icon="arrow-uturn-left" wire:click="returnPayroll" data-test="return-payroll">{{ __('payroll.return') }}</x-ui.button>
                        @endif

                        @if ($current->status === \App\Models\Payroll::APPROVED && $canCreate)
                            <div class="w-72">
                                <x-ui.form-select wire:model="payAccount" :label="__('payroll.paid_from')" required data-test="pay-account">
                                    <option value="">{{ __('payroll.choose') }}</option>
                                    @foreach ($cashAccounts as $code => $label)
                                        <option value="{{ $code }}">{{ $label }}</option>
                                    @endforeach
                                </x-ui.form-select>
                            </div>
                            <div class="w-44"><x-ui.form-input type="date" wire:model="payDate" :label="__('payroll.pay_date')" data-test="pay-date" /></div>
                            <x-ui.button tone="primary" icon="banknotes" wire:click="pay" data-test="pay-payroll">{{ __('payroll.pay') }}</x-ui.button>
                        @endif

                        @if ($current->voucher_id)
                            <p class="text-sm" data-test="payroll-voucher">{{ __('payroll.paid_by') }} <a href="{{ route(\App\Support\Navigation::routeName('vouchers'), ['voucher' => $current->voucher_id]) }}" wire:navigate class="font-semibold underline" dir="ltr">{{ $current->voucher_id }}</a></p>
                        @endif
                    </x-ui.action-bar>
                </div>
            </x-ui.panel>
        @endif
    @endif
</div>
