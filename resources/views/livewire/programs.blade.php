<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="programs">
    <x-ui.page-header :title="__('navigation.screens.programs')" :subtitle="__('programs.screen_intro')" :count="$programs->count()">
        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button tone="primary" icon="plus" wire:click="add" data-test="add-program">{{ __('programs.add') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    @if ($notice)
        <div class="rounded-lg border border-status-good bg-status-good-soft px-4 py-2 text-sm text-status-good" role="status" data-test="notice">{{ $notice }}</div>
    @endif
    @if ($problems !== [])
        <div class="rounded-lg border border-status-critical bg-status-critical-soft px-4 py-2 text-sm text-status-critical" role="alert" data-test="problems">
            @foreach ($problems as $problem)
                <p>{{ $problem }}</p>
            @endforeach
        </div>
    @endif

    @if ($editing !== '')
        <x-ui.panel :title="$editing === 'new' ? __('programs.add') : __('programs.edit')">
            <div class="flex flex-col gap-4 p-4" data-test="program-form">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.form-input wire:model="nameAr" :label="__('programs.name_ar')" required data-test="program-name-ar" />
                    <x-ui.form-input wire:model="nameEn" dir="ltr" :label="__('programs.name_en')" data-test="program-name-en" />
                </div>
                <x-ui.form-textarea wire:model="description" :label="__('programs.description')" rows="2" data-test="program-description" />
                <div class="flex gap-2">
                    <x-ui.button tone="primary" icon="check" wire:click="save" data-test="save-program">{{ __('programs.save') }}</x-ui.button>
                    <x-ui.button tone="ghost" wire:click="cancel">{{ __('programs.cancel') }}</x-ui.button>
                </div>
            </div>
        </x-ui.panel>
    @endif

    <x-ui.panel>
        <div class="fin-table-wrap">
            <table class="fin-table" data-test="program-list">
                <thead>
                    <tr>
                        <th>{{ __('programs.name_ar') }}</th>
                        <th>{{ __('programs.name_en') }}</th>
                        <th>{{ __('programs.description') }}</th>
                        <th>{{ __('programs.status_label') }}</th>
                        <th>{{ __('programs.projects') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($programs as $program)
                        @php($active = $program->status === \App\Enums\ProgramStatus::Active)
                        <tr wire:key="program-{{ $program->id }}" @class(['opacity-60' => ! $active])>
                            <td class="font-medium">{{ $program->name_ar }}</td>
                            <td dir="ltr" class="text-start">{{ $program->name_en }}</td>
                            <td class="text-sm">{{ $program->description ?? '—' }}</td>
                            <td><flux:badge size="sm" :color="$active ? 'green' : 'zinc'">{{ $program->status->label() }}</flux:badge></td>
                            <td class="text-sm" dir="ltr">
                                @if (($projects[$program->id] ?? []) === [])
                                    <span class="text-ink-muted">{{ __('programs.no_projects') }}</span>
                                @else
                                    {{ implode(', ', $projects[$program->id]) }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($canEdit)
                                    <x-ui.button size="sm" tone="ghost" icon="pencil-square" wire:click="edit({{ $program->id }})" :aria-label="__('programs.edit')" data-test="edit-program-{{ $program->id }}" />
                                    <x-ui.button size="sm" tone="ghost" :icon="$active ? 'pause' : 'play'" wire:click="toggle({{ $program->id }})" :aria-label="$active ? __('programs.switch_off') : __('programs.switch_on')" data-test="toggle-program-{{ $program->id }}" />
                                @endif
                                @if ($canDelete && ($counts[$program->id] ?? 0) === 0)
                                    <x-ui.button size="sm" tone="ghost" icon="trash" wire:click="delete({{ $program->id }})" wire:confirm="{{ __('programs.delete_confirm', ['name' => $program->name_ar]) }}" :aria-label="__('programs.delete')" data-test="delete-program-{{ $program->id }}" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="fin-empty">{{ __('programs.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.panel>
</div>
