<x-layouts.app :title="__('signatures.check_title')">
    <div class="flex flex-col gap-6 px-4 pb-10 lg:px-8" data-test="signature-check">
        <x-ui.page-header :title="__('signatures.check_title')" :subtitle="__('signatures.check_intro')" />

        <x-ui.panel class="flex flex-col gap-2 p-4 text-sm">
            <p><span class="text-secondary-medium dark:text-ink-muted">{{ __('signatures.code') }}:</span> <span dir="ltr" class="font-semibold">{{ $code }}</span></p>

            @if ($found === null)
                <p class="font-semibold text-status-critical" data-test="check-unknown">{{ __('signatures.check_unknown') }}</p>
            @else
                <p @class(['font-semibold', 'text-status-good' => $found['state'] === 'valid', 'text-status-warn' => in_array($found['state'], ['changed', 'unbound'], true), 'text-status-critical' => $found['state'] === 'tampered']) data-test="check-{{ $found['state'] }}">
                    {{ __('signatures.check_'.$found['state']) }}
                </p>
                <p>{{ __('signatures.check_who', ['name' => $found['name']]) }}</p>
                <p>{{ __('signatures.check_what', ['paper' => __('signatures.papers.'.$found['signature']->document_type), 'id' => $found['signature']->document_id, 'role' => \App\Services\Signatures\SignedPapers::roleLabel($found['signature']->role)]) }}</p>
                <p dir="ltr" class="text-start">{{ $found['signature']->signed_at->format('d/m/Y H:i') }}</p>
            @endif
        </x-ui.panel>
    </div>
</x-layouts.app>
