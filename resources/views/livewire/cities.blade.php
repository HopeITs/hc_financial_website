<div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="cities">
    <x-ui.page-header :title="__('navigation.screens.cities')" :subtitle="__('cities.intro')" :count="$cities->count()">
        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button tone="primary" icon="plus" wire:click="add" data-test="add-city">{{ __('cities.add') }}</x-ui.button>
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
        <x-ui.panel :title="$editing === 'new' ? __('cities.add') : __('cities.edit')" :subtitle="$editing === 'new' ? null : __('cities.rename_hint')">
            <div class="grid gap-4 p-4 sm:grid-cols-3" data-test="city-form">
                <x-ui.form-input wire:model="name" dir="ltr" :label="__('cities.name')" :help="__('cities.name_help')" required data-test="city-name" />
                <x-ui.form-input wire:model="nameAr" :label="__('cities.name_ar')" data-test="city-name-ar" />
                <div class="flex items-end gap-2">
                    <x-ui.button tone="primary" icon="check" wire:click="save" data-test="save-city">{{ __('cities.save') }}</x-ui.button>
                    <x-ui.button tone="ghost" wire:click="cancel">{{ __('cities.cancel') }}</x-ui.button>
                </div>
            </div>
        </x-ui.panel>
    @endif

    <x-ui.panel>
        <div class="fin-table-wrap">
            <table class="fin-table" data-test="city-list">
                <thead><tr><th>{{ __('cities.name') }}</th><th>{{ __('cities.name_ar') }}</th><th>{{ __('cities.state') }}</th><th>{{ __('cities.used_by') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($cities as $city)
                        <tr wire:key="city-{{ $city->id }}" @class(['opacity-60' => ! $city->is_active])>
                            <td dir="ltr" class="text-start font-medium">{{ $city->name }}</td>
                            <td>{{ $city->name_ar }}</td>
                            <td><flux:badge size="sm" :color="$city->is_active ? 'green' : 'zinc'">{{ $city->is_active ? __('cities.active') : __('cities.inactive') }}</flux:badge></td>
                            <td class="text-sm">
                                @if (($links[$city->id] ?? []) === [])
                                    <span class="text-ink-muted">{{ __('cities.unused') }}</span>
                                @else
                                    {{ collect($links[$city->id])->map(fn ($count, $kind) => __('cities.kinds.'.$kind).' ('.$count.')')->implode('، ') }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($canEdit)
                                    <x-ui.button size="sm" tone="ghost" icon="pencil-square" wire:click="edit({{ $city->id }})" :aria-label="__('cities.edit')" data-test="edit-city-{{ $city->id }}" />
                                    <x-ui.button size="sm" tone="ghost" :icon="$city->is_active ? 'pause' : 'play'" wire:click="toggle({{ $city->id }})" :aria-label="$city->is_active ? __('cities.switch_off') : __('cities.switch_on')" data-test="toggle-city-{{ $city->id }}" />
                                @endif
                                @if ($canDelete && ($links[$city->id] ?? []) === [])
                                    <x-ui.button size="sm" tone="ghost" icon="trash" wire:click="delete({{ $city->id }})" wire:confirm="{{ __('cities.delete_confirm', ['name' => $city->name]) }}" :aria-label="__('cities.delete')" data-test="delete-city-{{ $city->id }}" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="fin-empty">{{ __('cities.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.panel>
</div>
