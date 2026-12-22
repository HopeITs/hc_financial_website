<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="file-center">
    <x-ui.page-header :title="__('navigation.screens.filecenter')" :count="$page?->total()" :subtitle="__('file_center.intro')" />

    @if ($problem)
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="problem">{{ $problem }}</div>
    @endif

    <nav class="flex flex-wrap gap-2" aria-label="{{ __('navigation.screens.filecenter') }}">
        @foreach ($kinds as $one)
            <x-ui.button size="sm" :tone="$one === $kind ? 'neutral' : 'secondary'" :icon="$one === $kind ? 'folder-open' : 'folder'" wire:click="show('{{ $one }}')" aria-pressed="{{ $one === $kind ? 'true' : 'false' }}" data-test="kind-{{ $one }}">{{ __('file_center.kinds.'.$one) }}</x-ui.button>
        @endforeach
    </nav>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.form-select wire:model.live="year" :label="__('file_center.year')" data-test="year">
            <option value="">{{ __('file_center.all') }}</option>
            @foreach ($years as $one)
                <option value="{{ $one }}">{{ $one }}</option>
            @endforeach
        </x-ui.form-select>
        <x-ui.form-select wire:model.live="month" :label="__('file_center.month')" :searchable="false" data-test="month">
            <option value="">{{ __('file_center.all') }}</option>
            @foreach (range(1, 12) as $one)
                <option value="{{ sprintf('%02d', $one) }}">{{ sprintf('%02d', $one) }}</option>
            @endforeach
        </x-ui.form-select>
        <x-ui.form-select wire:model.live="project" :label="__('file_center.project')" data-test="project">
            <option value="">{{ __('file_center.all') }}</option>
            @foreach ($projects as $one)
                <option value="{{ $one->code }}">{{ $one->code }} · {{ $one->name }}</option>
            @endforeach
        </x-ui.form-select>
        <x-ui.form-input type="search" wire:model.live.debounce.400ms="search" :label="__('file_center.search')" :placeholder="__('file_center.search_hint')" data-test="search" />
    </div>

    <div class="flex flex-col gap-3">
        <p class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('file_center.hint') }}</p>
        @if ($filteredUrl || $everythingUrl)
            <div class="flex flex-wrap gap-3">
                @if ($filteredUrl)
                    <x-ui.button icon="arrow-down-tray" :href="$filteredUrl" data-test="download-filtered">{{ __('file_center.download_filtered') }}</x-ui.button>
                @endif
                @if ($everythingUrl)
                    <x-ui.button icon="archive-box-arrow-down" :href="$everythingUrl" data-test="download-everything">{{ __('file_center.download_everything') }}</x-ui.button>
                @endif
            </div>
        @endif
    </div>

    @forelse ($folders as $folder)
        <x-ui.panel wire:key="folder-{{ $kind }}-{{ $folder->id }}" data-test="folder-{{ $folder->id }}">
            <div class="flex items-start">
            @if ($folder->files() !== [])
                <span class="ps-4 pt-5"><flux:checkbox wire:model.live="picked" value="{{ $folder->id }}" aria-label="{{ __('file_center.pick_folder', ['title' => $folder->title]) }}" data-test="pick-{{ $folder->id }}" /></span>
            @endif
            {{-- `wire:ignore.self` keeps the folder open or closed, as the person left it, when the page refreshes. --}}
            <details class="group min-w-0 flex-1" wire:ignore.self>
                <summary class="flex cursor-pointer flex-wrap items-center gap-3 px-4 py-3 hover:bg-secondary-soft/40 dark:hover:bg-surface-2">
                    <flux:icon name="chevron-right" variant="micro" class="size-4 shrink-0 text-secondary-medium group-open:rotate-90 rtl:-scale-x-100 dark:text-ink-muted" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium text-secondary-dark dark:text-ink" dir="auto">{{ $folder->title }}</span>
                        <span class="block truncate text-sm text-secondary-medium dark:text-ink-muted">{{ collect([$folder->date?->format('d/m/Y'), $folder->project, $folder->detail])->filter()->implode(' · ') }}</span>
                    </span>
                    <flux:badge size="sm" color="zinc">{{ trans_choice('file_center.files', count($folder->files())) }}</flux:badge>
                    @if ($folder->missing() > 0)
                        <flux:badge size="sm" color="amber" data-test="missing-{{ $folder->id }}">{{ trans_choice('file_center.missing', $folder->missing()) }}</flux:badge>
                    @endif
                </summary>

                <div class="flex flex-col gap-3 border-t border-secondary-soft px-4 py-3 dark:border-line">
                    <ul role="list" class="flex flex-col gap-2">
                        @forelse ($folder->papers as $paper)
                            <li class="flex flex-wrap items-center gap-3 text-sm">
                                <span class="w-6 shrink-0 text-center tabular-nums text-secondary-medium dark:text-ink-muted" title="{{ __('file_center.step', ['number' => $paper->step]) }}">{{ $paper->step }}</span>
                                @if ($paper->state === \App\Services\Files\FilePaper::FILE)
                                    <flux:checkbox wire:model.live="picked" value="{{ $folder->id }}:{{ $paper->key }}" aria-label="{{ __('file_center.pick_file', ['name' => $paper->label]) }}" data-test="pick-{{ $folder->id }}-{{ $paper->key }}" />
                                    <flux:icon name="paper-clip" variant="micro" class="size-4 shrink-0 text-secondary-medium dark:text-ink-muted" />
                                    <a href="{{ $paper->url }}" target="_blank" rel="noopener" class="min-w-0 break-words text-primary hover:underline dark:text-brand-text">{{ $paper->label }}</a>
                                @elseif ($paper->state === \App\Services\Files\FilePaper::FORM)
                                    <flux:icon name="printer" variant="micro" class="size-4 shrink-0 text-secondary-medium dark:text-ink-muted" />
                                    <a href="{{ $paper->url }}" target="_blank" rel="noopener" class="min-w-0 break-words hover:underline">{{ $paper->label }}</a>
                                @else
                                    <flux:icon name="exclamation-triangle" variant="micro" class="size-4 shrink-0 text-status-warn" />
                                    <span class="text-status-warn">{{ $paper->label }} · {{ __('file_center.states.missing') }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="text-sm text-secondary-medium dark:text-ink-muted">{{ __('file_center.no_papers') }}</li>
                        @endforelse
                    </ul>
                    <div class="flex flex-wrap gap-3">
                        @if ($folder->files() !== [])
                            <x-ui.button size="sm" icon="arrow-down-tray" :href="$folderUrl($folder->id)" data-test="download-{{ $folder->id }}">{{ __('file_center.download_folder') }}</x-ui.button>
                        @endif
                        <x-ui.button size="sm" tone="ghost" icon="arrow-top-right-on-square" :href="$folder->url" wire:navigate>{{ __('file_center.open') }}</x-ui.button>
                    </div>
                </div>
            </details>
            </div>
        </x-ui.panel>
    @empty
        <x-ui.empty-state icon="folder" :heading="__('file_center.empty')" :body="__('file_center.empty_hint')" data-test="files-empty" />
    @endforelse

    {{ $page?->links() }}

    @if ($pickedUrl)
        <x-ui.action-bar class="items-center" data-test="picked-bar">
            <span class="text-sm text-secondary-medium dark:text-ink-muted">{{ trans_choice('file_center.picked', count($picked)) }}</span>
            <x-ui.button tone="ghost" wire:click="clearPicked">{{ __('file_center.clear') }}</x-ui.button>
            <x-ui.button tone="primary" icon="arrow-down-tray" :href="$pickedUrl" data-test="download-picked">{{ __('file_center.download_picked') }}</x-ui.button>
        </x-ui.action-bar>
    @endif
</div>
