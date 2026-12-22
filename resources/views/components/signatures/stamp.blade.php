@props(['signature' => null, 'role' => ''])
{{-- A signature on a printed form: its image, the day and the code that checks it (public/css/signatures.css). --}}
@if ($signature !== null)
    <span {{ $attributes->class(['sg-stamp']) }} data-test="print-signed-{{ $role }}">
        @if ($signature['image'])
            <img src="{{ $signature['image'] }}" alt="{{ $signature['name'] }}">
        @endif
        <small dir="ltr">{{ $signature['signed_at']->format('d/m/Y H:i') }}</small>
        <small dir="ltr">{{ $signature['code'] }}</small>
    </span>
@endif
