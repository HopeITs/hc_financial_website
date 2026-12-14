<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="projects-screen">
    <x-ui.page-header :title="__('navigation.screens.projects')" :subtitle="__('projects_admin.intro')" :count="$total" />

    @if ($notice)
        <div class="rounded-lg border border-secondary-soft bg-white px-4 py-2 text-sm dark:border-line dark:bg-surface-1" role="status" data-test="notice">{{ $notice }}</div>
    @endif
    @if ($problems !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="problems">
            @foreach ($problems as $problem)
                <p>{{ $problem }}</p>
            @endforeach
        </div>
    @endif

    {{-- Deleting a project: what goes with it, or why it can only be stopped. --}}
    @if ($removingProject !== null && $usage !== null)
        <x-ui.panel :title="__('projects_admin.delete_title', ['project' => $removingProject->code.' · '.$removingProject->name])" data-test="delete-preview">
            <div class="flex flex-col gap-4 p-4 text-sm">
                @if ($usage['history'] !== [])
                    <div class="rounded-lg border border-status-warn bg-status-warn-soft px-4 py-3 text-status-warn" data-test="delete-blocked">
                        <p class="font-bold">{{ __('projects_admin.blocked') }}</p>
                        <ul class="mt-2 list-disc ps-5">
                            @foreach ($usage['history'] as $what => $count)
                                <li>{{ trans_choice('projects_admin.history.'.$what, $count, ['count' => $count]) }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2">{{ __('projects_admin.blocked_hint') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($canStop && $canEdit && ! $removingProject->isStopped())
                            <x-ui.button tone="primary" icon="pause-circle" wire:click="stop({{ \Illuminate\Support\Js::from($removingProject->code) }})" data-test="stop-instead">{{ __('projects_admin.stop') }}</x-ui.button>
                        @endif
                        <x-ui.button tone="ghost" wire:click="cancelDelete">{{ __('projects_admin.cancel') }}</x-ui.button>
                    </div>
                @else
                    <p>{{ __('projects_admin.goes_with') }}</p>
                    <ul class="list-disc ps-5" data-test="delete-goes">
                        @forelse ($usage['setup'] as $what => $count)
                            <li>{{ trans_choice('projects_admin.setup.'.$what, $count, ['count' => $count]) }}</li>
                        @empty
                            <li>{{ __('projects_admin.nothing_else') }}</li>
                        @endforelse
                        @if ($usage['staff'] > 0)
                            <li>{{ trans_choice('projects_admin.staff_wait', $usage['staff'], ['count' => $usage['staff']]) }}</li>
                        @endif
                    </ul>
                    <p class="text-status-critical">{{ __('projects_admin.cannot_undo') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button tone="primary" icon="trash" wire:click="delete" data-test="confirm-delete">{{ __('projects_admin.delete_for_good') }}</x-ui.button>
                        <x-ui.button tone="ghost" wire:click="cancelDelete">{{ __('projects_admin.cancel') }}</x-ui.button>
                    </div>
                @endif
            </div>
        </x-ui.panel>
    @endif

    <x-ui.panel :title="__('navigation.screens.projects')" :count="$projects->count()">
        <x-slot:toolbar>
            <div class="flex flex-wrap items-end gap-2">
                <div class="w-60">
                    <x-ui.form-input type="search" wire:model.live.debounce.300ms="search" :label="__('projects_admin.search')" :placeholder="__('projects_admin.search_hint')" data-test="projects-search" />
                </div>
                @if ($canStop)
                    <x-ui.view-toggle wire-model="state" :active="$state" :label="__('projects_admin.state')" data-test="projects-state"
                        :options="[['key' => 'use', 'label' => __('projects_admin.in_use')], ['key' => 'stopped', 'label' => __('projects_admin.stopped_list')], ['key' => '', 'label' => __('projects_admin.all')]]" />
                @endif
            </div>
        </x-slot:toolbar>

        <x-ui.scroll-table :paginate="false">
            <table class="fin-table" data-test="projects-table">
                <thead>
                    <tr>
                        <th>{{ __('projects_admin.code') }}</th>
                        <th>{{ __('projects_admin.name') }}</th>
                        <th>{{ __('projects_admin.city') }}</th>
                        <th>{{ __('projects_admin.program') }}</th>
                        <th class="fin-num">{{ __('projects_admin.agreements') }}</th>
                        <th class="fin-num">{{ __('projects_admin.entries') }}</th>
                        <th>{{ __('projects_admin.state') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($projects as $project)
                        <tr wire:key="project-{{ $project->code }}" @class(['opacity-60' => $project->isStopped()]) data-test="project-{{ $project->code }}">
                            <td dir="ltr" class="text-start font-medium">{{ $project->code }}</td>
                            <td>
                                {{ $project->name }}
                                @if ($project->is_general_account)
                                    <flux:badge size="sm" class="ms-1">{{ __('projects_admin.general') }}</flux:badge>
                                @endif
                            </td>
                            <td>{{ $project->city ?: '—' }}</td>
                            <td>{{ $programs[$project->program_id] ?? '—' }}</td>
                            <td class="fin-num">{{ $agreements[$project->code] ?? 0 }}</td>
                            <td class="fin-num">{{ $entries[$project->code] ?? 0 }}</td>
                            <td>
                                @if ($project->isStopped())
                                    <flux:badge size="sm" color="zinc" data-test="stopped-{{ $project->code }}">{{ __('projects_admin.stopped_on', ['date' => $project->stopped_at->format('d/m/Y')]) }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="green">{{ __('projects_admin.in_use') }}</flux:badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($canStop && $canEdit)
                                    @if ($project->isStopped())
                                        <x-ui.button size="sm" tone="ghost" icon="play-circle" wire:click="reactivate({{ \Illuminate\Support\Js::from($project->code) }})" data-test="reactivate-{{ $project->code }}">{{ __('projects_admin.reactivate') }}</x-ui.button>
                                    @else
                                        <x-ui.button size="sm" tone="ghost" icon="pause-circle" wire:click="stop({{ \Illuminate\Support\Js::from($project->code) }})" wire:confirm="{{ __('projects_admin.stop_confirm') }}" data-test="stop-{{ $project->code }}">{{ __('projects_admin.stop') }}</x-ui.button>
                                    @endif
                                @endif
                                @if ($canDelete)
                                    <x-ui.button size="sm" tone="ghost" icon="trash" wire:click="askDelete({{ \Illuminate\Support\Js::from($project->code) }})" :aria-label="__('projects_admin.delete')" :tooltip="__('projects_admin.delete')" data-test="delete-{{ $project->code }}" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="fin-empty">{{ __('projects_admin.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.scroll-table>
    </x-ui.panel>
</div>
