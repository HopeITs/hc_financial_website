@php
    /*
     * One "New voucher" button in the top bar (finance request of 2026-12-10): it asks what kind of movement it is and
     * opens the screen that records it. Each kind shows only to those who may create on its screen.
     */
    $user = auth()->user();
    $kinds = [
        'single' => 'arrow-up-circle',
        'receipt' => 'arrow-down-circle',
        'transfers' => 'arrows-right-left',
        'advance' => 'hand-raised',
        'journal' => 'pencil-square',
        'multi' => 'table-cells',
    ];
    $shown = $user === null ? [] : array_filter($kinds, fn (string $icon, string $slug): bool => $user->canOnScreen($slug, \App\Enums\ScreenAction::Create), ARRAY_FILTER_USE_BOTH);
    $showOperations = $user?->canOnScreen('operations') ?? false;
@endphp

@if ($shown !== [])
    <flux:dropdown position="bottom" align="end">
        <x-ui.button tone="primary" size="sm" icon="plus" class="touch-manipulation" :aria-label="__('navigation.new_voucher.button')" data-test="new-voucher">
            <span class="hidden sm:inline">{{ __('navigation.new_voucher.button') }}</span>
        </x-ui.button>

        <flux:menu class="min-w-64">
            <flux:menu.heading>{{ __('navigation.new_voucher.question') }}</flux:menu.heading>
            @foreach ($shown as $slug => $icon)
                <flux:menu.item :icon="$icon" :href="route(\App\Support\Navigation::routeName($slug))" wire:navigate data-test="new-voucher-{{ $slug }}">
                    {{ __('navigation.new_voucher.kinds.'.$slug) }}
                </flux:menu.item>
            @endforeach
            @if ($showOperations)
                <flux:menu.separator />
                <flux:menu.item icon="squares-2x2" :href="route(\App\Support\Navigation::routeName('operations'))" wire:navigate data-test="new-voucher-operations">
                    {{ __('navigation.new_voucher.all') }}
                </flux:menu.item>
            @endif
        </flux:menu>
    </flux:dropdown>
@endif
