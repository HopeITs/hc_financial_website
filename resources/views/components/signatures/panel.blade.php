@props([
    'signed' => [],
    'maySign' => false,
    'hint' => false,
])

{{-- The signatures that stand on a paper, the button to sign one's own box, and for an approver without a signature how to
     set one up (finance request of 2026-12-22). Nothing when there is nothing to show. --}}
@if ($signed !== [] || $maySign || $hint)
    <x-ui.panel :title="__('signatures.on_paper')" class="flex flex-col gap-3 p-4" data-test="paper-signatures">
        @foreach ($signed as $role => $signature)
            <p class="text-sm" data-test="signed-{{ $role }}">
                {{ \App\Services\Signatures\SignedPapers::roleLabel($role) }}: <span class="font-semibold">{{ $signature['name'] }}</span>
                · <span dir="ltr">{{ $signature['signed_at']->format('d/m/Y H:i') }}</span>
                · <a href="{{ route('signatures.check', $signature['code']) }}" class="text-primary hover:underline dark:text-brand-text" dir="ltr" target="_blank">{{ $signature['code'] }}</a>
            </p>
        @endforeach
        @if ($maySign)
            <div class="flex flex-wrap items-end gap-3" data-test="sign-paper">
                <x-signatures.pin data-test="sign-pin" />
                <x-ui.button icon="pencil-square" wire:click="signPaper" data-test="sign-paper-button">{{ __('signatures.sign_paper') }}</x-ui.button>
            </div>
        @endif
        @if ($hint)
            <p class="text-sm text-secondary-medium dark:text-ink-muted" data-test="no-signature-hint">
                {{ __('signatures.no_signature_hint') }}
                <a href="{{ route('settings.my-signature') }}" wire:navigate class="text-primary hover:underline dark:text-brand-text">{{ __('signatures.set_up') }}</a>
            </p>
        @endif
    </x-ui.panel>
@endif
