{{-- The signing PIN beside an approve button, for a person who has a signature (App\Livewire\Concerns\SignsPapers). --}}
<div class="w-40">
    <x-ui.form-input type="password" inputmode="numeric" autocomplete="off" wire:model="signPin" :label="__('signatures.pin_to_sign')" data-test="{{ $attributes->get('data-test', 'approve-sign-pin') }}" />
</div>
