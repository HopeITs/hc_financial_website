<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8">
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

    @if ($current === null)
        <x-ui.page-header :title="__('navigation.screens.vouchers')" :subtitle="__('vouchers.intro')" :count="$list->total()">
            <x-slot:actions>
                <x-ui.button icon="arrow-down-tray" wire:click="export" data-test="export-vouchers">{{ __('vouchers.export') }}</x-ui.button>
                @can('screen', ['vouchers', 'create'])
                    <x-ui.button icon="arrow-up-tray" :href="route(\App\Support\Navigation::routeName('multi'))" wire:navigate data-test="import-vouchers">{{ __('vouchers.import') }}</x-ui.button>
                    <x-ui.button tone="primary" icon="plus" :href="route('entries.vouchers.create')" wire:navigate data-test="new-voucher">{{ __('ledger.builder.title') }}</x-ui.button>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        {{-- The vouchers waiting for approval are a tab of the list (finance decision of 2026-11-25). --}}
        <div class="flex flex-wrap gap-2" role="tablist" data-test="status-tabs">
            @foreach (['' => __('vouchers.tab_all'), 'pending_approval' => __('vouchers.tab_pending', ['count' => $pendingCount])] as $value => $label)
                <button type="button" role="tab" wire:click="$set('status', '{{ $value }}')" aria-selected="{{ $status === $value ? 'true' : 'false' }}" data-test="tab-{{ $value === '' ? 'all' : 'pending' }}"
                    class="border-b-2 px-3 py-1.5 text-sm font-medium {{ $status === $value ? 'border-primary text-primary dark:border-brand dark:text-brand-text' : 'border-transparent text-secondary-medium dark:text-ink-muted' }}">{{ $label }}</button>
            @endforeach
        </div>

        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('vouchers.type') }}" data-test="type-chips">
            <button type="button" wire:click="setType('')" aria-pressed="{{ $type === '' ? 'true' : 'false' }}"
                class="rounded-full border px-3 py-1 text-sm {{ $type === '' ? 'border-primary bg-primary text-white' : 'border-secondary-light bg-white text-secondary-dark dark:border-line-strong dark:bg-surface-2 dark:text-ink' }}">{{ __('vouchers.all_types') }}</button>
            @foreach ($types as $option)
                <button type="button" wire:click="setType('{{ $option->value }}')" aria-pressed="{{ $type === $option->value ? 'true' : 'false' }}" title="{{ $option->label() }}" data-test="chip-{{ $option->value }}"
                    class="rounded-full border px-3 py-1 text-sm {{ $type === $option->value ? 'border-primary bg-primary text-white' : 'border-secondary-light bg-white text-secondary-dark dark:border-line-strong dark:bg-surface-2 dark:text-ink' }}"><span dir="ltr">{{ $option->value }}</span></button>
            @endforeach
        </div>

        <div class="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6" data-test="voucher-filters">
            <x-ui.form-input wire:model.live.debounce.300ms="search" :label="__('vouchers.search')" :placeholder="__('vouchers.search')" />
            <x-ui.form-select wire:model.live="status" :label="__('vouchers.status_label')" :placeholder="__('vouchers.all_statuses')">
                @foreach ($statuses as $option)
                    <option value="{{ $option }}">{{ __('vouchers.status.'.$option) }}</option>
                @endforeach
            </x-ui.form-select>
            <x-ui.month-filter />
            <x-ui.form-input type="date" wire:model.live="from" :label="__('vouchers.from')" />
            <x-ui.form-input type="date" wire:model.live="to" :label="__('vouchers.to')" />
        </div>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
            <label class="flex items-center gap-2 text-sm text-secondary-dark dark:text-ink">
                <input type="checkbox" wire:model.live="withRejected" @disabled($status !== '') data-test="with-rejected" />
                {{ __('vouchers.include_rejected') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-secondary-dark dark:text-ink">
                <input type="checkbox" wire:model.live="mine" data-test="only-mine" />
                {{ __('vouchers.only_mine') }}
            </label>
            {{-- The vouchers that keep their papers, or those still missing them (2026-12-18). --}}
            <div class="flex items-center gap-1 text-sm" role="group" aria-label="{{ __('voucher_files.filter') }}" data-test="files-filter">
                <flux:icon.paper-clip variant="micro" class="size-4 text-secondary-medium dark:text-ink-muted" />
                @foreach (['' => __('voucher_files.filter_all'), 'with' => __('voucher_files.filter_with'), 'without' => __('voucher_files.filter_without')] as $value => $label)
                    <button type="button" wire:click="$set('files', '{{ $value }}')" aria-pressed="{{ $files === $value ? 'true' : 'false' }}" data-test="files-{{ $value === '' ? 'all' : $value }}"
                        class="rounded-full border px-2.5 py-0.5 {{ $files === $value ? 'border-primary bg-primary text-white' : 'border-secondary-light bg-white text-secondary-dark dark:border-line-strong dark:bg-surface-2 dark:text-ink' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <x-ui.scroll-table :paginate="false">
            <table class="fin-table" data-test="voucher-list">
                <thead>
                    <tr>
                        <th class="w-8">
                            <input type="checkbox" wire:click="togglePage(@js($pageIds))" @checked($pageIds !== [] && array_diff($pageIds, $selected) === [])
                                aria-label="{{ __('vouchers.select_page') }}" data-test="select-page" />
                        </th>
                        <th>{{ __('vouchers.number') }}</th>
                        <th>{{ __('vouchers.date') }}</th>
                        <th>{{ __('vouchers.type') }}</th>
                        <th>{{ __('vouchers.description') }}</th>
                        <th class="fin-num">{{ __('vouchers.amount') }}</th>
                        <th>{{ __('vouchers.prepared_by') }}</th>
                        <th>{{ __('vouchers.status_label') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($list as $row)
                        @php
                            $badge = $row->trashed() ? 'rejected' : $row->status->value;
                        @endphp
                        <tr wire:key="voucher-{{ $row->id }}" @if (in_array($row->id, $amended, true)) data-amended @endif>
                            <td><input type="checkbox" wire:model.live="selected" value="{{ $row->id }}" aria-label="{{ __('vouchers.select_row', ['number' => $row->id]) }}" /></td>
                            <td dir="ltr" class="whitespace-nowrap text-start">
                                <a href="{{ route('entries.vouchers', ['voucher' => $row->id]) }}" wire:navigate class="font-medium text-primary hover:underline dark:text-brand-text">{{ $row->id }}</a>
                                @if (in_array($row->id, $amended, true))
                                    <flux:badge size="sm" color="amber" title="{{ __('vouchers.amended_hint') }}" data-test="amended-badge">{{ __('vouchers.amended') }}</flux:badge>
                                @endif
                                @if (($fileCounts[$row->id] ?? 0) > 0)
                                    <span class="ms-1 inline-flex items-center gap-0.5 text-xs text-secondary-medium dark:text-ink-muted" title="{{ trans_choice('voucher_files.count', (int) $fileCounts[$row->id], ['count' => (int) $fileCounts[$row->id]]) }}" data-test="files-{{ $row->id }}"><flux:icon.paper-clip variant="micro" class="size-3.5" />{{ $fileCounts[$row->id] }}</span>
                                @endif
                            </td>
                            <td dir="ltr" class="whitespace-nowrap text-start">{{ $row->date->toDateString() }}</td>
                            <td title="{{ $row->type->label() }}"><span dir="ltr">{{ $row->type->value }}</span></td>
                            <td>{{ $row->description ?: '—' }}</td>
                            <td class="fin-num"><x-money :amount="$amounts[$row->id] ?? '0.00'" currency="USD" /></td>
                            <td>{{ $names[$row->prepared_by] ?? '—' }}</td>
                            <td><x-ui.status-badge :status="$badge" :label="__('vouchers.status.'.$badge)" final /></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="fin-empty" data-test="no-vouchers">{{ __('vouchers.no_match') }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr data-test="voucher-totals">
                        <td colspan="5">
                            <span data-test="selected-count">{{ __('common.selected_of', ['selected' => count($selected), 'total' => $list->total()]) }}</span>
                            @if ($selected !== [])
                                <button type="button" wire:click="clearSelection" class="ms-2 text-primary hover:underline dark:text-brand-text">{{ __('vouchers.clear_selection') }}</button>
                            @endif
                            @if ($selected !== [] && $selectedPending > 0)
                                @can('screen', ['vouchers', 'approve'])
                                    @if ($hasSignature)
                                        <span class="ms-3 inline-block w-40 align-middle"><x-ui.form-input type="password" inputmode="numeric" autocomplete="off" wire:model="signPin" :label="__('signatures.pin_to_sign')" data-test="bulk-sign-pin" /></span>
                                    @endif
                                    <x-ui.button tone="primary" size="sm" icon="check" class="ms-3" wire:click="approveSelected" wire:confirm="{{ __('vouchers.bulk_approve_confirm', ['count' => $selectedPending]) }}" data-test="approve-selected">{{ __('vouchers.bulk_approve', ['count' => $selectedPending]) }}</x-ui.button>
                                @endcan
                            @endif
                        </td>
                        <td class="fin-num" colspan="3">
                            <div>{{ __('common.page_total') }}: <x-money :amount="$pageTotal" currency="USD" /></div>
                            @if ($selected !== [])
                                <div data-test="selected-total">{{ __('common.selected_total') }}: <x-money :amount="$selectedTotal" currency="USD" /></div>
                            @endif
                        </td>
                    </tr>
                </tfoot>
            </table>
        </x-ui.scroll-table>

        {{ $list->links() }}
    @else
        @php
            $badge = $voucher->trashed() ? 'rejected' : $voucher->status->value;
        @endphp

        <div>
            <a href="{{ route('entries.vouchers') }}" wire:navigate class="text-sm text-secondary-medium hover:underline dark:text-ink-muted">{{ __('vouchers.back') }}</a>
        </div>

        <x-ui.page-header :title="$voucher->id" :subtitle="$voucher->description ?: __('vouchers.no_description')">
            <x-slot:actions>
                <a href="{{ route('entries.vouchers.print', ['voucher' => $voucher->id]) }}" target="_blank" rel="noopener" class="page-action" data-test="print-voucher">{{ __('vouchers.print') }}</a>
                @can('screen', ['vouchers', 'create'])
                    <x-ui.button tone="action" icon="document-duplicate" :href="route('entries.vouchers.create', ['copy' => $voucher->id])" wire:navigate data-test="copy-voucher">{{ __('vouchers.copy') }}</x-ui.button>
                @endcan
                <x-ui.status-badge size="lg" :status="$badge" :label="__('vouchers.status.'.$badge)" final data-test="voucher-status" />
            </x-slot:actions>
        </x-ui.page-header>

        @if ($rejection)
            <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-3 text-sm text-status-critical" data-test="rejection">
                <p class="font-semibold">{{ __('vouchers.rejected_by', ['name' => $names[$rejection->changed_by] ?? '—', 'when' => $rejection->created_at?->format('Y-m-d H:i')]) }}</p>
                <p class="mt-1">{{ $rejection->reason }}</p>
            </div>
        @endif

        <x-ui.panel class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4" data-test="voucher-summary">
            <div><p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('vouchers.type') }}</p><p>{{ $voucher->type->label() }} <span dir="ltr" class="text-secondary-medium dark:text-ink-muted">({{ $voucher->type->value }})</span></p></div>
            <div><p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('vouchers.date') }}</p><p dir="ltr" class="text-start">{{ $voucher->date->toDateString() }}</p></div>
            <div><p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('vouchers.prepared_by') }}</p><p>{{ $names[$voucher->prepared_by] ?? '—' }}</p></div>
            <div>
                <p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('vouchers.approved_by') }}</p>
                <p>{{ $voucher->approved_by ? ($names[$voucher->approved_by] ?? '—').' · '.$voucher->approved_at?->format('Y-m-d H:i') : '—' }}</p>
            </div>
        </x-ui.panel>

        {{-- The supporting document, for the donor's report (finance request of 2026-11-26). --}}
        <x-ui.panel :title="__('voucher_documents.title')" data-test="voucher-document">
            @can('screen', ['vouchers', 'create'])
                @if (! $editDocument)
                    <x-slot:toolbar>
                        <x-ui.button size="sm" icon="pencil-square" wire:click="openDocument" data-test="edit-document">{{ __('voucher_documents.edit') }}</x-ui.button>
                    </x-slot:toolbar>
                @endif
            @endcan
            @if ($editDocument)
                <form wire:submit="saveDocument" class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.form-select wire:model="documentType" :label="__('voucher_documents.type')" data-test="doc-type">
                        <option value="">—</option>
                        @foreach (\App\Services\Ledger\VoucherDocuments::TYPES as $documentOption)
                            <option value="{{ $documentOption }}">{{ __('voucher_documents.types.'.$documentOption) }}</option>
                        @endforeach
                    </x-ui.form-select>
                    <x-ui.form-input wire:model="documentNumber" dir="ltr" :label="__('voucher_documents.number')" data-test="doc-number" />
                    <div class="sm:col-span-2">
                        <x-ui.form-input wire:model="descriptionEn" dir="ltr" :label="__('voucher_documents.description_en')" data-test="doc-en" />
                    </div>
                    <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                        <x-ui.button type="submit" tone="primary" icon="check" data-test="save-document">{{ __('voucher_documents.save') }}</x-ui.button>
                        <x-ui.button tone="ghost" wire:click="$set('editDocument', false)">{{ __('voucher_documents.cancel') }}</x-ui.button>
                    </div>
                </form>
            @else
                <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4 text-sm">
                    <div><p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('voucher_documents.type') }}</p><p>{{ $voucher->document_type ? __('voucher_documents.types.'.$voucher->document_type) : '—' }}</p></div>
                    <div><p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('voucher_documents.number') }}</p><p dir="ltr" class="text-start">{{ $voucher->document_number ?? '—' }}</p></div>
                    <div class="sm:col-span-2"><p class="type-label text-secondary-medium dark:text-ink-muted">{{ __('voucher_documents.description_en') }}</p><p dir="ltr" class="text-start">{{ $voucher->description_en ?? '—' }}</p></div>
                </div>
            @endif
        </x-ui.panel>

        @if ($voucher->reverses_id)
            <div class="rounded-lg border border-status-warning bg-status-warning-soft px-4 py-3 text-sm" data-test="reversal-note">
                <p class="font-semibold">{{ __('vouchers.reverse.reverses') }} <a href="{{ route('entries.vouchers', ['voucher' => $voucher->reverses_id]) }}" wire:navigate class="underline" dir="ltr">{{ $voucher->reverses_id }}</a></p>
                <p class="mt-1">{{ $voucher->reversal_reason }}</p>
            </div>
        @endif

        @if ($reversedBy)
            <div class="rounded-lg border border-secondary-light px-4 py-3 text-sm dark:border-ink-muted/30" data-test="reversed-note">
                {{ __('vouchers.reverse.reversed_by') }} <a href="{{ route('entries.vouchers', ['voucher' => $reversedBy]) }}" wire:navigate class="underline" dir="ltr">{{ $reversedBy }}</a>
            </div>
        @endif

        @if ($canChange)
            <x-ui.panel class="flex flex-wrap items-center gap-3 p-4" data-test="change-actions">
                <x-ui.button icon="pencil-square" :href="route('entries.vouchers.edit', ['voucher' => $voucher->id])" wire:navigate data-test="edit-voucher">{{ __('vouchers.pending_change.edit') }}</x-ui.button>
                <x-ui.button icon="trash" wire:click="openDelete" data-test="delete-voucher">{{ __('vouchers.pending_change.delete') }}</x-ui.button>
                <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('vouchers.pending_change.hint') }}</p>
            </x-ui.panel>

            <x-ui.modal wire:model.self="showDelete" size="md" :title="__('vouchers.pending_change.delete_title', ['number' => $voucher->id])" submit="deleteVoucher" close="closeDelete" :required-note="true" data-test="delete-modal">
                <x-ui.form-textarea wire:model="deleteReason" :label="__('vouchers.pending_change.delete_reason')" required data-test="delete-reason" />

                <x-slot:actions>
                    <x-ui.button type="submit" tone="primary" data-test="confirm-delete">{{ __('vouchers.pending_change.delete') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.modal>
        @endif

        @if ($canReverse)
            <x-ui.panel class="flex flex-wrap items-center gap-3 p-4" data-test="reverse-actions">
                <x-ui.button wire:click="openReverse" data-test="reverse">{{ __('vouchers.reverse.button') }}</x-ui.button>
                <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('vouchers.reverse.hint') }}</p>
            </x-ui.panel>

            <x-ui.modal wire:model.self="showReverse" size="md" :title="__('vouchers.reverse.title', ['number' => $voucher->id])" submit="reverse" close="closeReverse" :required-note="true" data-test="reverse-modal">
                <x-ui.form-textarea wire:model="reverseReason" :label="__('vouchers.reverse.reason')" required />

                <x-slot:actions>
                    <x-ui.button type="submit" tone="primary" data-test="confirm-reverse">{{ __('vouchers.reverse.button') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.modal>
        @endif

        @if ($budgetOpen !== [] || $budgetDecisions->isNotEmpty())
            <x-ui.panel :title="__('budget.panel_title')" :subtitle="$budgetOpen !== [] ? __('budget.panel_hint') : null" class="p-0" data-test="budget-control">
                @if ($budgetOpen !== [])
                    <ul class="flex flex-col gap-3 p-4 text-sm" data-test="budget-open">
                        @foreach ($budgetOpen as $exception)
                            <li wire:key="budget-open-{{ $exception['match'] }}" class="flex flex-col gap-2 rounded-lg border border-status-warn bg-status-warn-soft px-3 py-2 text-status-warn">
                                @if ($exception['kind'] === 'overrun')
                                    <span>{{ __('budget.overrun_line', ['line' => $exception['budget_line_key']]) }}
                                        <span dir="ltr">{{ __('budget.overrun_figures', ['budget' => $exception['budget'], 'spent' => $exception['spent'], 'amount' => $exception['amount'], 'currency' => $exception['currency']]) }}</span>
                                    </span>
                                @else
                                    <span>{{ __('budget.outside_line', ['project' => $exception['project_code'], 'account' => $exception['account_code']]) }}
                                        <x-money :amount="$exception['amount']" currency="USD" />
                                    </span>
                                    @if ($canDecideBudget)
                                        <x-ui.form-segmented wire:model="budgetChoices.{{ $exception['match'] }}" :label="__('budget.outside_choice')" :options="[
                                            ['value' => 'keep', 'label' => __('budget.choice_keep'), 'test' => 'choice-keep'],
                                            ['value' => 'core', 'label' => __('budget.choice_core'), 'test' => 'choice-core'],
                                        ]" class="max-w-xl" />
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if ($canDecideBudget)
                        <form wire:submit="decideBudget" class="flex flex-col gap-3 border-t border-secondary-soft p-4 dark:border-line" data-test="budget-decide-form">
                            <x-ui.form-textarea wire:model="budgetReason" :label="__('budget.reason')" rows="2" required data-test="budget-reason" />
                            <div><x-ui.button type="submit" tone="primary" data-test="budget-decide">{{ __('budget.decide') }}</x-ui.button></div>
                        </form>
                    @else
                        <p class="border-t border-secondary-soft px-4 py-3 text-sm text-secondary-medium dark:border-line dark:text-ink-muted" data-test="budget-waiting">{{ __('budget.waiting_fm') }}</p>
                    @endif
                @endif

                @if ($budgetDecisions->isNotEmpty())
                    <ul class="flex flex-col gap-1 border-t border-secondary-soft px-4 py-3 text-sm first:border-t-0 dark:border-line" data-test="budget-decisions">
                        @foreach ($budgetDecisions as $decision)
                            <li wire:key="budget-decision-{{ $decision->id }}">
                                {{ $decision->kind === 'overrun' ? __('budget.decided_overrun', ['line' => $decision->budget_line_key]) : __('budget.decided_outside_'.$decision->decision, ['project' => $decision->project_code, 'account' => $decision->account_code]) }}
                                · {{ $names[$decision->decided_by] ?? '—' }} · <span dir="ltr">{{ $decision->created_at?->format('d/m/Y') }}</span>
                                <span class="block text-secondary-medium dark:text-ink-muted">{{ $decision->reason }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>
        @endif

        @if ($showActions || $signed !== [] || ($isOwn && $hasSignature && ! isset($signed['prepared']) && ! $voucher->trashed()))
            <x-ui.panel :title="__('signatures.on_paper')" class="flex flex-col gap-3 p-4" data-test="voucher-signatures">
                @foreach (['prepared', 'approved'] as $role)
                    @isset($signed[$role])
                        <p class="text-sm" data-test="signed-{{ $role }}">
                            {{ __('signatures.roles.'.$role) }}: <span class="font-semibold">{{ $signed[$role]['name'] }}</span>
                            · <span dir="ltr">{{ $signed[$role]['signed_at']?->format('d/m/Y H:i') }}</span>
                            · <a href="{{ route('signatures.check', $signed[$role]['code']) }}" class="text-primary hover:underline dark:text-brand-text" dir="ltr" target="_blank">{{ $signed[$role]['code'] }}</a>
                        </p>
                    @endisset
                @endforeach
                @if ($isOwn && $hasSignature && ! isset($signed['prepared']) && ! $voucher->trashed())
                    <div class="flex flex-wrap items-end gap-3" data-test="sign-prepared">
                        <x-ui.form-input type="password" inputmode="numeric" autocomplete="off" wire:model="signPin" :label="__('signatures.pin_to_sign')" data-test="prepared-sign-pin" />
                        <x-ui.button icon="pencil-square" wire:click="signPrepared" data-test="sign-prepared-button">{{ __('signatures.sign_prepared') }}</x-ui.button>
                    </div>
                @endif
                @if ($showActions && ! $hasSignature)
                    <p class="text-sm text-secondary-medium dark:text-ink-muted" data-test="no-signature-hint">
                        {{ __('signatures.no_signature_hint') }}
                        <a href="{{ route('settings.my-signature') }}" wire:navigate class="text-primary hover:underline dark:text-brand-text">{{ __('signatures.set_up') }}</a>
                    </p>
                @endif
            </x-ui.panel>
        @endif

        @if ($showActions)
            <x-ui.panel class="flex flex-wrap items-center gap-3 p-4" data-test="approval-actions">
                @if ($hasSignature && ! $isOwn)
                    <x-ui.form-input type="password" inputmode="numeric" autocomplete="off" wire:model="signPin" :label="__('signatures.pin_to_sign')" data-test="approve-sign-pin" />
                @endif
                <x-ui.button tone="primary" wire:click="approve" :disabled="! $canApprove" data-test="approve">{{ __('vouchers.approve') }}</x-ui.button>
                <x-ui.button wire:click="openReject" :disabled="$isOwn" data-test="reject">{{ __('vouchers.reject') }}</x-ui.button>
                @if ($isOwn)
                    <p class="text-sm text-secondary-medium dark:text-ink-muted" data-test="own-note">{{ __('vouchers.own_note') }}</p>
                @elseif (! $canApprove)
                    <p class="text-sm text-secondary-medium dark:text-ink-muted" data-test="limit-note">{{ __('vouchers.limit_note') }}</p>
                @endif
            </x-ui.panel>
        @endif

        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-secondary-dark dark:text-ink">{{ __('vouchers.lines') }}</h2>
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="voucher-lines">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('vouchers.account') }}</th>
                            <th>{{ __('vouchers.project') }}</th>
                            <th>{{ __('vouchers.tags') }}</th>
                            <th>{{ __('vouchers.currency') }}</th>
                            <th class="fin-num">{{ __('vouchers.debit') }}</th>
                            <th class="fin-num">{{ __('vouchers.credit') }}</th>
                            <th class="fin-num">{{ __('vouchers.rate') }}</th>
                            <th class="fin-num">{{ __('vouchers.debit') }} USD</th>
                            <th class="fin-num">{{ __('vouchers.credit') }} USD</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($voucher->lines as $line)
                            <tr wire:key="line-{{ $line->id }}">
                                <td class="text-secondary-medium dark:text-ink-muted">{{ $line->line_no }}</td>
                                <td><span dir="ltr">{{ $line->account_code }}</span> · {{ $line->account?->localizedName() }}</td>
                                <td dir="ltr" class="text-start">{{ $line->project_code ?? '—' }}</td>
                                <td class="text-sm">{{ collect([$line->budget_line_key, $line->fund_source?->label(), $line->contact, $line->center])->filter()->implode(' · ') ?: '—' }}</td>
                                <td dir="ltr" class="text-start">{{ $line->currency }}</td>
                                <td class="fin-num"><x-money :amount="$line->debit_orig" /></td>
                                <td class="fin-num"><x-money :amount="$line->credit_orig" /></td>
                                <td class="fin-num" dir="ltr">{{ rtrim(rtrim($line->rate, '0'), '.') }}</td>
                                <td class="fin-num"><x-money :amount="$line->debit_usd" /></td>
                                <td class="fin-num"><x-money :amount="$line->credit_usd" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold">
                            <td colspan="8">{{ __('vouchers.total') }}</td>
                            <td class="fin-num"><x-money :amount="$totalDebit" /></td>
                            <td class="fin-num"><x-money :amount="$totalCredit" /></td>
                        </tr>
                    </tfoot>
                </table>
            </x-ui.scroll-table>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-secondary-dark dark:text-ink">{{ __('vouchers.attachments') }}</h2>
            <x-ui.panel class="flex flex-col gap-3 p-4" data-test="voucher-attachments">
                <p class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('voucher_files.attachments_hint') }}</p>
                @forelse ($voucher->attachments as $file)
                    <p class="flex flex-wrap items-center gap-2 text-sm" wire:key="file-{{ $file->id }}" data-test="attachment-{{ $file->id }}">
                        <a href="{{ route('entries.vouchers.file', ['voucher' => $voucher->id, 'attachment' => $file->id]) }}" target="_blank" rel="noopener" class="font-medium text-primary hover:underline dark:text-brand-text" dir="ltr">{{ $file->original_name }}</a>
                        <span class="text-secondary-medium dark:text-ink-muted" dir="ltr">{{ number_format($file->size / 1024, 1) }} KB</span>
                        @if ($canRemoveFiles)
                            <x-ui.button size="sm" tone="ghost" icon="trash" wire:click="removeAttachment({{ $file->id }})" wire:confirm="{{ __('voucher_files.remove_confirm') }}" :aria-label="__('voucher_files.remove')" data-test="remove-attachment-{{ $file->id }}" />
                        @endif
                    </p>
                @empty
                    <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('vouchers.no_attachments') }}</p>
                @endforelse

                @if ($canAttach)
                    <form wire:submit="attachFiles" class="flex flex-wrap items-end gap-3 border-t border-secondary-soft pt-3 dark:border-line" data-test="attach-files">
                        <x-ui.form-input type="file" multiple wire:model="newFiles" accept=".pdf,.jpg,.jpeg,.png" :label="__('voucher_files.choose')" data-test="attach-input" />
                        <x-ui.button type="submit" tone="primary" icon="paper-clip" wire:loading.attr="disabled" wire:target="newFiles,attachFiles" data-test="attach-save">{{ __('voucher_files.save') }}</x-ui.button>
                    </form>
                    @error('newFiles') <p class="text-sm text-status-critical">{{ $message }}</p> @enderror
                    @error('newFiles.*') <p class="text-sm text-status-critical">{{ $message }}</p> @enderror
                @endif
            </x-ui.panel>
        </section>

        @if ($sources !== [])
            <section class="flex flex-col gap-3" data-test="voucher-sources">
                <h2 class="text-base font-semibold text-secondary-dark dark:text-ink">{{ __('voucher_files.sources_title') }}</h2>
                <x-ui.panel class="flex flex-col gap-2 p-4">
                    <p class="text-xs text-secondary-medium dark:text-ink-muted">{{ __('voucher_files.sources_hint') }}</p>
                    <ul class="flex flex-col gap-1 text-sm">
                        @foreach ($sources as $source)
                            <li><a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="text-primary hover:underline dark:text-brand-text">{{ $source['label'] }}</a></li>
                        @endforeach
                    </ul>
                </x-ui.panel>
            </section>
        @endif

        <section class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-secondary-dark dark:text-ink">{{ __('vouchers.audit') }}</h2>
            <x-ui.scroll-table :paginate="false">
                <table class="fin-table" data-test="voucher-audit">
                    <thead>
                        <tr>
                            <th>{{ __('vouchers.when') }}</th>
                            <th>{{ __('vouchers.who') }}</th>
                            <th>{{ __('vouchers.action') }}</th>
                            <th>{{ __('vouchers.change') }}</th>
                            <th>{{ __('vouchers.reason') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($audits as $audit)
                            <tr wire:key="audit-{{ $audit->id }}">
                                <td dir="ltr" class="whitespace-nowrap text-start">{{ $audit->created_at?->format('Y-m-d H:i') }}</td>
                                <td>{{ $names[$audit->changed_by] ?? '—' }}</td>
                                <td>{{ __('vouchers.audit_action.'.$audit->action) }}</td>
                                <td>{{ $audit->field ? $audit->field.': '.($audit->old_value ?? '—').' → '.($audit->new_value ?? '—') : '—' }}</td>
                                <td>{{ $audit->reason ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.scroll-table>
        </section>

        @if ($showActions)
            <x-ui.modal wire:model.self="showReject" size="md" :title="__('vouchers.reject_title', ['number' => $voucher->id])" submit="reject" close="closeReject" :required-note="true" data-test="reject-modal">
                <x-ui.form-textarea wire:model="rejectReason" :label="__('vouchers.reject_reason_label')" :help="__('vouchers.reject_help')" required />

                <x-slot:actions>
                    <x-ui.button type="submit" tone="primary" data-test="confirm-reject">{{ __('vouchers.reject') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.modal>
        @endif
    @endif
</div>
