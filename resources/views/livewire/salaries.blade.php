@php
    $cell = 'w-full min-w-20 rounded-md border border-secondary-light bg-white px-2 py-1.5 text-sm text-secondary-dark disabled:opacity-60 dark:border-field-line dark:bg-surface-2 dark:text-ink';
@endphp

<div @class(['flex flex-col gap-6', 'px-4 pb-10 lg:px-8' => ! $embedded]) data-test="salaries" x-data="unsavedGuard" data-unsaved-message="{{ __('drafts.leave_warning') }}" x-on:form-clean.window="clean()">
    @unless ($embedded)
        <x-ui.page-header :title="__('salaries.title')" :subtitle="__('salaries.intro')" />
    @else
        <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('salaries.intro') }}</p>
    @endunless

    <x-ui.form-draft :saved-at="$draftSavedAt" :notice="$draftNotice" />

    @if ($notice)
        <div class="rounded-lg border border-secondary-soft bg-white px-4 py-2 text-sm dark:border-line dark:bg-surface-1" role="status" data-test="notice">{{ $notice }}</div>
    @endif
    @if ($failures !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="failures">
            @foreach ($failures as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <x-ui.panel class="grid gap-4 p-4 sm:grid-cols-3" data-test="split-header">
        @if ($staff->isNotEmpty())
            <x-ui.form-select wire:model.live="employeeId" :label="__('salaries.employee')" :placeholder="__('salaries.choose')" required data-test="split-employee">
                @if ($employeeId !== '' && ! $staff->contains('employee_id', (int) $employeeId))
                    <option value="{{ $employeeId }}">#{{ $employeeId }} {{ $employeeName }}</option>
                @endif
                @foreach ($staff as $member)
                    <option value="{{ $member->employee_id }}">#{{ $member->employee_id }} · {{ $member->name }}@if ($member->project_code) · {{ $member->project_code }}@endif</option>
                @endforeach
            </x-ui.form-select>
        @else
            <x-ui.form-input type="number" min="1" wire:model.live.debounce.400ms="employeeId" :label="__('salaries.employee_id')" required />
        @endif
        <x-ui.form-input wire:model="employeeName" :label="__('salaries.employee_name')" />
        <x-ui.form-input type="date" wire:model="changeDate" :label="__('salaries.change_date')" :help="__('salaries.change_help')" required />
    </x-ui.panel>

    <x-ui.scroll-table :paginate="false">
        <table class="fin-table" data-test="split-rows">
            <thead>
                <tr>
                    <th>#</th>
                    <th class="min-w-64">{{ __('salaries.budget_line') }}</th>
                    <th class="min-w-28">{{ __('salaries.percent') }}</th>
                    <th><span class="sr-only">{{ __('salaries.remove') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($splitRows as $i => $row)
                    <tr wire:key="split-{{ $i }}">
                        <td class="text-secondary-medium dark:text-ink-muted">{{ $i + 1 }}</td>
                        <td>
                            <x-ui.form-select bare wire:model="splitRows.{{ $i }}.budget_line" :label="(__('salaries.budget_line'))">
                                <option value="">—</option>
                                @foreach ($budgetLines as $budgetLine)
                                    <option value="{{ $budgetLine->key }}">{{ $budgetLine->project_code }} · {{ $budgetLine->name }} · {{ $budgetLine->account_code }}</option>
                                @endforeach
                            </x-ui.form-select>
                        </td>
                        <td><input type="text" inputmode="decimal" dir="ltr" wire:model="splitRows.{{ $i }}.percent" class="{{ $cell }}" aria-label="{{ __('salaries.percent') }}"></td>
                        <td><x-ui.button tone="ghost" wire:click="removeSplitRow({{ $i }})" :aria-label="__('salaries.remove')">✕</x-ui.button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-ui.scroll-table>

    <x-ui.action-bar>
        <x-ui.button wire:click="addSplitRow" icon="plus">{{ __('salaries.add_row') }}</x-ui.button>
        <x-ui.button wire:click="loadSplit" data-test="load-split">{{ __('salaries.splits.load') }}</x-ui.button>
        @if ($canCreate)
            <x-ui.button tone="primary" wire:click="saveSplit" x-on:click="leaving()" data-test="save-split">{{ __('salaries.splits.save') }}</x-ui.button>
            <x-ui.button wire:click="saveDraft" data-test="save-draft">{{ __('drafts.save') }}</x-ui.button>
        @endif
    </x-ui.action-bar>
</div>
