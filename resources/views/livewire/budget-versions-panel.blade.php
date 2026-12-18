<div class="flex flex-col gap-4" data-test="budget-versions">
    @if ($notice)
        <div class="rounded-lg border border-secondary-soft bg-white px-4 py-2 text-sm dark:border-line dark:bg-surface-1" role="status" data-test="versions-notice">{{ $notice }}</div>
    @endif

    @if ($problems !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="versions-problems">
            @foreach ($problems as $problem)
                <p>{{ $problem }}</p>
            @endforeach
        </div>
    @endif

    @if ($changed && $waiting === null)
        <div class="rounded-lg border border-status-warn bg-status-warn-soft px-4 py-2 text-sm text-status-warn" role="status" data-test="versions-changed">{{ __('budget.changed_since') }}</div>
    @endif

    <x-ui.panel :title="__('budget.versions_title')" :subtitle="__('budget.versions_hint')" :count="$versions->count()">
        <div class="fin-table-wrap">
            <table class="fin-table" data-test="versions-table">
                <thead>
                    <tr>
                        <th>{{ __('budget.version') }}</th>
                        <th>{{ __('budget.saved_by') }}</th>
                        <th>{{ __('budget.version_reason') }}</th>
                        <th>{{ __('budget.donor_approval') }}</th>
                        <th>{{ __('budget.approval') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($versions as $version)
                        <tr wire:key="version-{{ $version->id }}">
                            <td>{{ $version->isOriginal() ? __('budget.original') : __('budget.revision', ['number' => $version->number - 1]) }}</td>
                            <td>{{ $people[$version->created_by] ?? '—' }} · <span dir="ltr">{{ $version->created_at?->format('d/m/Y') }}</span></td>
                            <td class="whitespace-normal">{{ $version->reason ?? '—' }}</td>
                            <td>
                                @if ($version->approval_file_path)
                                    <a href="{{ route('funding.agreements.version-file', ['contract' => $contract->id, 'version' => $version->id]) }}" class="underline">{{ $version->approval_file_name }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($version->isApproved())
                                    <flux:badge size="sm" color="green">{{ __('budget.approved_by', ['name' => $people[$version->approved_by] ?? '—', 'date' => $version->approved_at->format('d/m/Y')]) }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="amber">{{ __('budget.waiting_approval') }}</flux:badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if (! $version->isApproved() && $canApprove)
                                    <x-ui.button size="sm" tone="primary" wire:click="approve({{ $version->id }})" wire:confirm="{{ __('budget.approve_confirm') }}" data-test="approve-version-{{ $version->number }}">{{ __('budget.approve') }}</x-ui.button>
                                @endif
                                @if (! $version->isApproved() && $canWithdraw)
                                    <x-ui.button size="sm" tone="ghost" wire:click="withdraw({{ $version->id }})" wire:confirm="{{ __('budget.withdraw_confirm') }}" data-test="withdraw-version-{{ $version->number }}">{{ __('budget.withdraw') }}</x-ui.button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="fin-empty">{{ __('budget.no_versions') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($canSave)
            <form wire:submit="saveVersion" class="flex flex-col gap-3 border-t border-secondary-soft p-4 dark:border-line" data-test="version-form">
                @if ($isFirst)
                    <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('budget.save_original_hint') }}</p>
                    <div><x-ui.button type="submit" tone="primary" icon="bookmark" data-test="save-original">{{ __('budget.save_original') }}</x-ui.button></div>
                @else
                    <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('budget.save_revision_hint') }}</p>
                    <x-ui.form-textarea wire:model="reason" :label="__('budget.version_reason')" rows="2" required data-test="version-reason" />
                    <div class="flex flex-col gap-1">
                        <span class="text-sm font-medium text-secondary-dark dark:text-ink">{{ __('budget.donor_approval') }} <span class="text-status-critical">*</span></span>
                        <input type="file" wire:model="donorApproval" accept=".pdf,.jpg,.jpeg,.png" class="text-sm" data-test="version-file">
                        @error('donorApproval') <span class="text-xs text-status-critical">{{ $message }}</span> @enderror
                    </div>
                    <div><x-ui.button type="submit" tone="primary" icon="bookmark" data-test="save-revision">{{ __('budget.save_revision') }}</x-ui.button></div>
                @endif
            </form>
        @elseif ($waiting !== null)
            <p class="border-t border-secondary-soft px-4 py-3 text-sm text-secondary-medium dark:border-line dark:text-ink-muted">{{ __('budget.one_waiting') }}</p>
        @endif
    </x-ui.panel>

    @if ($compare['approved_number'] !== null)
        <x-ui.panel :title="__('budget.compare_title')" :subtitle="__('budget.compare_hint', ['currency' => $contract->currency])">
            <x-ui.scroll-table :per-page="25">
                <table class="fin-table" data-test="versions-compare">
                    <thead>
                        <tr>
                            <th>{{ __('budget.project') }}</th>
                            <th>{{ __('budget.line') }}</th>
                            <th class="fin-num">{{ __('budget.original') }}</th>
                            <th class="fin-num">{{ $compare['approved_number'] === 1 ? __('budget.original') : __('budget.revision', ['number' => $compare['approved_number'] - 1]) }}</th>
                            <th class="fin-num">{{ __('budget.today') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr wire:key="compare-{{ $line->key }}">
                                <td dir="ltr" class="text-start">{{ $line->project_code }}</td>
                                <td>{{ $line->name }}</td>
                                <td class="fin-num">@if (isset($compare['original'][$line->key]))<x-money :amount="$compare['original'][$line->key]" />@else — @endif</td>
                                <td class="fin-num">@if (isset($compare['approved'][$line->key]))<x-money :amount="$compare['approved'][$line->key]" />@else <flux:badge size="sm" color="amber">{{ __('budget.new_line') }}</flux:badge> @endif</td>
                                <td class="fin-num"><x-money :amount="$line->budget" /></td>
                            </tr>
                        @endforeach
                        @foreach ($removedKeys as $key)
                            <tr wire:key="compare-removed-{{ $key }}">
                                <td dir="ltr" class="text-start">{{ \Illuminate\Support\Str::before($key, '|') }}</td>
                                <td>{{ \Illuminate\Support\Str::after($key, '|') }} <flux:badge size="sm" color="zinc">{{ __('budget.removed_line') }}</flux:badge></td>
                                <td class="fin-num">@if (isset($compare['original'][$key]))<x-money :amount="$compare['original'][$key]" />@else — @endif</td>
                                <td class="fin-num"><x-money :amount="$compare['approved'][$key]" /></td>
                                <td class="fin-num">—</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.scroll-table>
        </x-ui.panel>
    @endif
</div>
